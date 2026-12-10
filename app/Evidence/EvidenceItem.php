<?php

declare(strict_types=1);

namespace App\Evidence;

use App\Incidents\Incident;
use App\Models\Principal;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use App\Timeline\Track;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * One acquisition of bytes (`EVD-n`): its provenance is set at registration and never changes; only intake progress does.
 *
 * @property string $id
 * @property string $incident_id
 * @property string $registered_by
 * @property string $source
 * @property string $original_path
 * @property string $collector
 * @property CarbonImmutable $acquired_at
 * @property string $claimed_sha256
 * @property int $claimed_size
 * @property string|null $source_uri
 * @property EvidenceState $state
 * @property string|null $upload_id
 * @property int|null $part_size
 * @property string|null $evidence_object_id
 * @property string|null $actual_sha256
 * @property int|null $actual_size
 * @property string|null $failure
 * @property CarbonImmutable|null $verified_at
 * @property Sensitivity $sensitivity
 * @property Track|null $default_track
 * @property string|null $derived_from_evidence_item_id
 * @property string|null $agent_run_id
 * @property CarbonImmutable $created_at
 * @property-read Incident $incident
 * @property-read Principal $registrar
 * @property-read EvidenceObject|null $object
 * @property-read EvidenceItem|null $derivedFrom
 */
final class EvidenceItem extends Model
{
    use HasDisplayReference, HasUuids;

    protected $table = 'evidence_items';

    protected $guarded = [];

    /** Who is acting for the next audited change; null is the system (a queued job). */
    private ?string $actorId = null;

    protected static function booted(): void
    {
        self::created(static fn (self $item) => AuditTrail::append(AuditEntity::EvidenceItems, $item->id, AuditAction::Created, $item->registered_by, null, $item->getAttributes()));

        self::updated(static function (self $item): void {
            AuditTrail::append(AuditEntity::EvidenceItems, $item->id, AuditAction::Updated, $item->actorId, $item->getRawOriginal(), $item->getAttributes());
            $item->actorId = null;
        });
    }

    /**
     * Change intake progress with its audit row in one transaction. `$by` is the acting Principal, null for a job.
     *
     * @param  array<string, mixed>  $changes
     */
    public function advance(array $changes, ?Principal $by = null): void
    {
        DB::transaction(function () use ($changes, $by): void {
            $this->actorId = $by?->id;
            $this->update($changes);
        });
    }

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Evidence;
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function registrar(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'registered_by');
    }

    /** @return BelongsTo<EvidenceObject, $this> */
    public function object(): BelongsTo
    {
        return $this->belongsTo(EvidenceObject::class, 'evidence_object_id');
    }

    /** @return BelongsTo<EvidenceItem, $this> the Item this Derived Evidence was made from */
    public function derivedFrom(): BelongsTo
    {
        return $this->belongsTo(self::class, 'derived_from_evidence_item_id');
    }

    public function isDerived(): bool
    {
        return $this->derived_from_evidence_item_id !== null;
    }

    /** Parts the upload is split into: ceil(claimed size / part size). */
    public function partCount(): int
    {
        assert($this->part_size !== null && $this->part_size > 0);

        return max(1, intdiv($this->claimed_size + $this->part_size - 1, $this->part_size));
    }

    /** What part `$number` (1-based) must weigh: the part size, or the remainder for the last. */
    public function expectedPartSize(int $number): int
    {
        assert($this->part_size !== null);

        return $number < $this->partCount() ? $this->part_size : $this->claimed_size - $this->part_size * ($this->partCount() - 1);
    }

    protected function casts(): array
    {
        return [
            'state' => EvidenceState::class,
            'sensitivity' => Sensitivity::class,
            'default_track' => Track::class,
            'acquired_at' => 'immutable_datetime',
            'verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'claimed_size' => 'integer',
            'actual_size' => 'integer',
            'part_size' => 'integer',
        ];
    }

    /**
     * The Incident's Evidence Items the viewer may see, by reference, with what the response shows loaded.
     *
     * @return Builder<self>
     */
    public static function listing(EvidenceVisibility $visibility, Incident $incident): Builder
    {
        return $visibility->scope(self::query())->where('incident_id', $incident->id)->with(['incident', 'registrar', 'object', 'derivedFrom'])->orderBy('reference_number');
    }

    /** The Incident's Evidence Item named by id or `EVD-n` that the viewer may see; 404 otherwise. */
    public static function inIncident(EvidenceVisibility $visibility, Incident $incident, string $reference): self
    {
        return self::seenInIncident($visibility, $incident, $reference) ?? throw new NotFoundHttpException;
    }

    /** As `inIncident`, or null. */
    public static function seenInIncident(EvidenceVisibility $visibility, Incident $incident, string $reference): ?self
    {
        return $visibility->scope(self::query())->where('incident_id', $incident->id)->whereIdOrReference($reference)->first();
    }

    /** The Incident's Evidence Item named by id or `EVD-n`, whoever may see it, or null. */
    public static function findInIncident(Incident $incident, string $reference): ?self
    {
        return self::query()->where('incident_id', $incident->id)->whereIdOrReference($reference)->first();
    }
}
