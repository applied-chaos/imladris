<?php

declare(strict_types=1);

namespace App\Observations;

use App\Agents\AgentRun;
use App\Incidents\Incident;
use App\Models\Principal;
use App\References\HasDisplayReference;
use App\References\ReferenceType;
use App\Timeline\Track;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * What a source recorded (`OBS-n`), cited by Evidence References (ADR 0045, 0046, 0049). Immutable: the model and the database
 * both refuse changes. `event` and `source_fields` are canonical JSON text; read them with `eventTree()` and `sourceTree()`.
 *
 * @property string $id
 * @property string $incident_id
 * @property ObservationKind $kind
 * @property int|null $class_uid
 * @property string|null $ocsf_version
 * @property string|null $summary
 * @property string|null $event
 * @property string $source_fields
 * @property CarbonImmutable|null $occurred_earliest
 * @property CarbonImmutable|null $occurred_latest
 * @property string|null $source_timestamp
 * @property string|null $source_timezone
 * @property bool|null $timezone_assumed
 * @property CarbonImmutable|null $recorded_at
 * @property CarbonImmutable|null $discovered_at
 * @property CarbonImmutable $imported_at
 * @property ExtractionMethod $method
 * @property string $tool
 * @property string|null $tool_version
 * @property Track|null $track
 * @property string|null $agent_run_id
 * @property string $submitted_by
 * @property string $fingerprint
 * @property CarbonImmutable|null $purged_at
 * @property-read Incident $incident
 * @property-read Principal $submitter
 * @property-read AgentRun|null $agentRun
 * @property-read Collection<int, ObservationEvidence> $citations
 * @property-read Collection<int, ObservationEntity> $links
 * @property-read Retraction|null $retraction
 */
final class Observation extends Model
{
    use HasDisplayReference, HasUuids;

    public $timestamps = false;

    protected $table = 'observations';

    protected $guarded = [];

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Observation;
    }

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new \LogicException('Observations are immutable; retract a wrong one instead.'));
        self::deleting(static fn (): never => throw new \LogicException('Observations are never deleted.'));
    }

    protected function casts(): array
    {
        return [
            'kind' => ObservationKind::class,
            'method' => ExtractionMethod::class,
            'track' => Track::class,
            'class_uid' => 'integer',
            'timezone_assumed' => 'boolean',
            'occurred_earliest' => 'immutable_datetime',
            'occurred_latest' => 'immutable_datetime',
            'recorded_at' => 'immutable_datetime',
            'discovered_at' => 'immutable_datetime',
            'imported_at' => 'immutable_datetime',
            'purged_at' => 'immutable_datetime',
        ];
    }

    /** @return array<string, mixed>|null the OCSF event, `{}` as an empty array */
    public function eventTree(): ?array
    {
        return $this->event === null ? null : self::tree($this->event);
    }

    /** @return array<string, mixed> */
    public function sourceTree(): array
    {
        return self::tree($this->source_fields);
    }

    /** @return array<string, mixed> */
    private static function tree(string $json): array
    {
        $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        /** @var array<string, mixed> $tree */
        $tree = is_array($decoded) ? $decoded : [];

        return $tree;
    }

    /** @return BelongsTo<Incident, $this> */
    public function incident(): BelongsTo
    {
        return $this->belongsTo(Incident::class);
    }

    /** @return BelongsTo<Principal, $this> */
    public function submitter(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'submitted_by');
    }

    /** @return BelongsTo<AgentRun, $this> */
    public function agentRun(): BelongsTo
    {
        return $this->belongsTo(AgentRun::class);
    }

    /** @return HasMany<ObservationEvidence, $this> */
    public function citations(): HasMany
    {
        return $this->hasMany(ObservationEvidence::class)->orderBy('position');
    }

    /** @return HasMany<ObservationEntity, $this> */
    public function links(): HasMany
    {
        return $this->hasMany(ObservationEntity::class)->orderBy('id');
    }

    /** @return HasOne<Retraction, $this> */
    public function retraction(): HasOne
    {
        return $this->hasOne(Retraction::class);
    }

    /**
     * The Incident's Observation named by id or `OBS-n` that the viewer may see; 404 otherwise.
     *
     * @param  list<string>  $with
     */
    public static function inIncident(ObservationVisibility $visibility, Incident $incident, string $reference, array $with = []): self
    {
        return $visibility->scope(self::query())->with($with)->where('observations.incident_id', $incident->id)->whereIdOrReference($reference)->first() ?? throw new NotFoundHttpException;
    }

    /** The Incident's Observation named by id or `OBS-n`, whoever may see it, or null. */
    public static function findInIncident(Incident $incident, string $reference): ?self
    {
        return self::query()->where('incident_id', $incident->id)->whereIdOrReference($reference)->first();
    }
}
