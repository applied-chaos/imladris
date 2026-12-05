<?php

declare(strict_types=1);

namespace App\Observations;

use App\Models\Principal;
use App\Observations\Kinds\ReferenceField;
use App\Records\Record;
use App\Records\ReviewState;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Something seen in one Incident (ADR 0001); it may be wrong. Kind-specific facts are in `details`; links to a Host or
 * target Observation are foreign keys and every other typed reference is a row of `observation_references` (ADR 0029),
 * written by passing a `references` map (field to Observation id, or list of ids) to `change()` or `create()`. A merged Observation stays as a tombstone with `merged_into_id` set.
 *
 * @property string $incident_id
 * @property Kind $kind
 * @property string $code
 * @property string $natural_key
 * @property string $name
 * @property array<string, mixed> $details
 * @property ReviewState $review_state
 * @property string|null $host_id
 * @property string|null $target_id
 * @property string|null $merged_into_id
 * @property int $reference_revision
 * @property-read Principal $author
 * @property-read self|null $host
 * @property-read self|null $target
 * @property-read self|null $mergedInto
 * @property-read Collection<int, ObservationReference> $referenceRows
 */
final class Observation extends Record
{
    protected function auditIncidentId(): string
    {
        return $this->incident_id;
    }

    protected function casts(): array
    {
        return [
            ...parent::casts(),
            'kind' => Kind::class,
            'details' => 'array',
            'review_state' => ReviewState::class,
        ];
    }

    /**
     * Observations that are neither merged away nor deleted.
     *
     * @param  Builder<self>  $query
     */
    public function scopeLive(Builder $query): void
    {
        $query->whereNull('merged_into_id');
    }

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /** @return BelongsTo<self, $this> */
    public function host(): BelongsTo
    {
        return $this->belongsTo(self::class, 'host_id');
    }

    /** @return BelongsTo<self, $this> */
    public function target(): BelongsTo
    {
        return $this->belongsTo(self::class, 'target_id');
    }

    /** @return BelongsTo<self, $this> */
    public function mergedInto(): BelongsTo
    {
        return $this->belongsTo(self::class, 'merged_into_id');
    }

    /** @return HasMany<ObservationReference, $this> */
    public function referenceRows(): HasMany
    {
        return $this->hasMany(ObservationReference::class, 'observation_id')->orderBy('field')->orderBy('position');
    }

    /**
     * The row-backed references as Observation ids: a field to one id (or null), a list field to its ids in order.
     *
     * @return array<string, string|list<string>|null>
     */
    public function referenceIds(): array
    {
        $fields = $this->kind->definition()->rowReferences();
        $ids = array_map(static fn (ReferenceField $f): ?array => $f->list ? [] : null, $fields);
        if ($fields === []) {
            return $ids;
        }
        foreach (ObservationReference::query()->where('observation_id', $this->id)->whereIn('field', array_keys($fields))->orderBy('field')->orderBy('position')->get() as $row) {
            if ($fields[$row->field]->list) {
                $list = $ids[$row->field];
                assert(is_array($list));
                $list[] = $row->referenced_id;
                $ids[$row->field] = $list;
            } else {
                $ids[$row->field] = $row->referenced_id;
            }
        }

        return $ids;
    }

    public function change(int $expectedVersion, array $changes, Principal $author): static
    {
        if (array_key_exists('references', $changes) && $changes['references'] == $this->referenceIds()) {
            unset($changes['references']);
        }
        $changed = parent::change($expectedVersion, $changes, $author);
        $this->unsetRelation('referenceRows');

        return $changed;
    }

    /**
     * The attributes as the API shows them: `details` plus the codes of referenced Observations.
     *
     * @return array<string, mixed>
     */
    public function facts(): array
    {
        $attributes = $this->details;
        $definition = $this->kind->definition();
        $references = $definition->references();
        if (array_key_exists('host', $references)) {
            $attributes['host'] = $this->host?->code;
        }
        if (array_key_exists('target', $references)) {
            $attributes['target'] = $this->target?->code;
        }
        $rows = $definition->rowReferences();
        if ($rows !== []) {
            $this->loadMissing('referenceRows.referenced');
            foreach ($rows as $field => $reference) {
                $codes = $this->referenceRows->where('field', $field)->map(static fn (ObservationReference $r): string => $r->referenced->code)->values()->all();
                $attributes[$field] = $reference->list ? $codes : ($codes[0] ?? null);
            }
        }

        return $attributes;
    }

    protected static function booted(): void
    {
        parent::booted();

        self::creating(static fn (self $o) => $o->stageReferences());
        self::updating(static function (self $o): void {
            $o->stageReferences();
            if ($o->stagedReferences !== null) {
                $o->referencesBefore = $o->referenceIds();
                $o->replaceReferences($o->stagedReferences);
                $o->reference_revision++;
            }
        });
        self::created(static function (self $o): void {
            if ($o->stagedReferences !== null) {
                $o->replaceReferences($o->stagedReferences);
            }
            $o->forgetStaged();
        });
        self::updated(static fn (self $o) => $o->forgetStaged());
    }

    protected function auditExtras(bool $after): array
    {
        if ($this->kind->definition()->rowReferences() === []) {
            return [];
        }
        $ids = $after ? ($this->stagedReferences ?? $this->referenceIds()) : ($this->referencesBefore ?? $this->referenceIds());
        $all = array_merge(...array_map(static fn (string|array|null $v): array => is_array($v) ? $v : [$v], array_values($ids)));
        $codes = Observation::withTrashed()->whereIn('id', array_filter($all))->pluck('code', 'id')->all();
        $code = static fn (string $id): string => is_string($codes[$id] ?? null) ? $codes[$id] : $id;

        return ['references' => array_map(static fn (string|array|null $v): string|array|null => is_array($v) ? array_map($code, $v) : ($v === null ? null : $code($v)), $ids)];
    }

    /** @var array<string, string|list<string>|null>|null */
    private ?array $stagedReferences = null;

    /** @var array<string, string|list<string>|null>|null */
    private ?array $referencesBefore = null;

    private function stageReferences(): void
    {
        if (! array_key_exists('references', $this->attributes)) {
            return;
        }
        $staged = $this->attributes['references'];
        unset($this->attributes['references']);
        assert(is_array($staged));
        /** @var array<string, string|list<string>|null> $staged */
        $this->stagedReferences = $staged;
    }

    private function forgetStaged(): void
    {
        $this->stagedReferences = null;
        $this->referencesBefore = null;
        $this->unsetRelation('referenceRows');
    }

    /** @param array<string, string|list<string>|null> $ids */
    private function replaceReferences(array $ids): void
    {
        ObservationReference::query()->where('observation_id', $this->id)->delete();
        foreach ($ids as $field => $value) {
            foreach (is_array($value) ? $value : ($value === null ? [] : [$value]) as $position => $id) {
                ObservationReference::query()->create(['observation_id' => $this->id, 'field' => $field, 'position' => $position, 'referenced_id' => $id]);
            }
        }
    }
}
