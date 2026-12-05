<?php

declare(strict_types=1);

namespace App\Records;

use App\Incidents\AuditEntryRecorded;
use App\Incidents\Incident;
use App\Models\Principal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The base of every mutable record (ADR 0002, 0016, 0019); callers set `author_id` before saving, as every write is audited.
 *
 * @property string $id
 * @property int $version
 * @property string|null $author_id
 * @property Tlp|null $tlp
 * @property Pap|null $pap
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property CarbonImmutable|null $deleted_at
 */
abstract class Record extends Model
{
    use HasUuids, SoftDeletes;

    protected $guarded = [];

    private ?string $actorId = null;

    /** The Incident this record belongs to, or null for system-wide records. */
    abstract protected function auditIncidentId(): ?string;

    /** The record's public code (INC-0001), or null for records that have none. */
    /** @param Builder<static> $query */
    public function scopeNewestFirst(Builder $query): void
    {
        $query->orderByDesc('created_at')->orderByDesc('id');
    }

    protected function auditCode(): ?string
    {
        return null;
    }

    /**
     * Facts kept outside the row (such as an Observation's references) that its audit snapshot still carries.
     *
     * @return array<string, mixed>
     */
    protected function auditExtras(bool $after): array
    {
        return [];
    }

    protected static function booted(): void
    {
        static::deleting(static function (): never {
            throw new LogicException('Records are never deleted; tombstone them with Record::tombstone().');
        });

        static::creating(static function (self $record): void {
            $record->version = 1;
        });

        static::updating(static function (self $record): void {
            $stored = $record->getOriginal('version');
            assert(is_int($stored));
            $record->version = $stored + 1;
        });

        static::created(static fn (self $record) => $record->audit('created', null, $record->getAttributes()));

        static::updated(static function (self $record): void {
            $tombstoned = $record->wasChanged('deleted_at') && $record->deleted_at !== null;
            $record->audit($tombstoned ? 'deleted' : 'updated', $record->getRawOriginal(), $record->getAttributes());
        });
    }

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'tlp' => Tlp::class,
            'pap' => Pap::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    /**
     * Applies changes if `$expectedVersion` is still the stored version and returns the fresh record.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     * @throws UniqueConstraintViolationException
     */
    public function change(int $expectedVersion, array $changes, Principal $author): static
    {
        return $this->apply($expectedVersion, $changes, $author, $author);
    }

    /**
     * Like `change()` for a decision about someone else's record (a review): the audit row names `$actor`, `author_id` stays.
     *
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     */
    public function changeAs(Principal $actor, int $expectedVersion, array $changes): static
    {
        return $this->apply($expectedVersion, $changes, null, $actor);
    }

    /**
     * @param  array<string, mixed>  $changes
     *
     * @throws StaleRecord
     */
    private function apply(int $expectedVersion, array $changes, ?Principal $author, Principal $actor): static
    {
        return DB::transaction(function () use ($expectedVersion, $changes, $author, $actor): static {
            $stored = static::query()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();
            if ($stored->version !== $expectedVersion) {
                throw new StaleRecord($stored);
            }

            $stored->actorId = $actor->id;
            $stored->forceFill($author === null ? $changes : [...$changes, 'author_id' => $author->id])->save();

            return $stored;
        });
    }

    /** @throws StaleRecord */
    public function tombstone(int $expectedVersion, Principal $author): static
    {
        return $this->change($expectedVersion, ['deleted_at' => Date::now()], $author);
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(string $action, ?array $before, ?array $after): void
    {
        if ($this->author_id === null) {
            throw new LogicException(static::class.' was saved without an Author.');
        }
        $actorId = $this->actorId ?? $this->author_id;

        $incidentId = $this->auditIncidentId();
        $sequence = DB::table('audit_log')->insertGetId([
            'occurred_at' => Date::now(),
            'author_id' => $actorId,
            'incident_id' => $incidentId,
            'entity_type' => $this->getTable(),
            'entity_id' => $this->getKey(),
            'action' => $action,
            'before' => $before === null ? null : json_encode([...$before, ...$this->auditExtras(false)], JSON_THROW_ON_ERROR),
            'after' => $after === null ? null : json_encode([...$after, ...$this->auditExtras(true)], JSON_THROW_ON_ERROR),
        ], 'sequence');

        if ($incidentId !== null) {
            $incidentCode = $this instanceof Incident ? $this->code : Incident::query()->whereKey($incidentId)->value('code');
            assert(is_string($incidentCode));
            AuditEntryRecorded::dispatch($incidentCode, $this->getTable(), $this->auditCode(), $action, $sequence);
        }
    }
}
