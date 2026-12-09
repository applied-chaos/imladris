<?php

declare(strict_types=1);

namespace App\Records;

use App\Incidents\Incident;
use App\Incidents\IncidentOwnership;
use App\Models\Principal;
use App\Support\Scalar;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * A read-only view of one `audit_log` row. Rows are written only by AuditTrail.
 *
 * @property int $sequence
 * @property CarbonImmutable $occurred_at
 * @property string|null $author_id
 * @property AuditEntity $entity_type
 * @property string $entity_id
 * @property AuditAction $action
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property-read Principal|null $author
 */
final class AuditEntry extends Model
{
    public $timestamps = false;

    protected $table = 'audit_log';

    protected $primaryKey = 'sequence';

    /** @return BelongsTo<Principal, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(Principal::class, 'author_id');
    }

    /**
     * Rows about the Incident (and, with `$descendants`, its sub-incidents) and every row they own
     * (IncidentOwnership::audited()), including tombstoned ones, plus the estate Entities and Vulnerabilities they touch and
     * their Agents' creation and tokens. The sign-in allowlist is not part of an Incident's history.
     *
     * @param  Builder<AuditEntry>  $query
     */
    public function scopeForIncident(Builder $query, Incident $incident, bool $descendants = true): void
    {
        $incidentIds = $descendants ? $incident->treeIds() : [$incident->id];
        $query->where(static function (Builder $any) use ($incidentIds): void {
            foreach (IncidentOwnership::audited() as $owned) {
                $any->orWhere(static fn (Builder $one) => $one
                    ->where('entity_type', $owned->table)
                    ->whereIn('entity_id', $owned->idsFor($incidentIds)));
            }
            $any->orWhereExists(static fn (QueryBuilder $kept) => $kept->selectRaw('1')->from('purge_audit_history')
                ->whereColumn('purge_audit_history.entity_type', 'audit_log.entity_type')->whereColumn('purge_audit_history.entity_id', 'audit_log.entity_id')
                ->whereIn('purge_audit_history.incident_reference', array_values(Incident::query()->whereIn('id', $incidentIds)->get()->map(static fn (Incident $i): string => $i->reference)->all())));
            $any->orWhere(static fn (Builder $one) => $one->where('entity_type', AuditEntity::Entities->value)->whereIn('entity_id', IncidentOwnership::touchedEntityIds($incidentIds)));
            $any->orWhere(static fn (Builder $one) => $one->where('entity_type', AuditEntity::Vulnerabilities->value)->whereIn('entity_id', IncidentOwnership::touchedVulnerabilityIds($incidentIds)));
            $any->orWhere(static fn (Builder $one) => $one->where('entity_type', AuditEntity::Principals->value)->whereIn('entity_id', IncidentOwnership::actingAgentIds($incidentIds)));
        });
    }

    /**
     * The reference of the Incident each entry belongs to, by sequence.
     *
     * @param  iterable<AuditEntry>  $entries
     * @return array<int, string>
     */
    public static function incidentReferences(iterable $entries): array
    {
        $byType = [];
        foreach ($entries as $entry) {
            $byType[$entry->entity_type->value][] = $entry->entity_id;
        }

        $incidentOf = [];
        foreach (IncidentOwnership::audited() as $owned) {
            $incidentOf[$owned->table] = $owned->incidentsOf(array_values(array_unique($byType[$owned->table] ?? [])));
        }
        $references = Incident::query()->whereIn('id', array_values(array_unique(array_merge(...array_values($incidentOf)))))->get()->keyBy('id');

        $found = [];
        $missing = [];
        foreach ($entries as $entry) {
            $incidentId = $incidentOf[$entry->entity_type->value][$entry->entity_id] ?? null;
            if ($incidentId !== null && isset($references[$incidentId])) {
                $found[$entry->sequence] = $references[$incidentId]->reference;
            } else {
                $missing[] = $entry;
            }
        }

        // Rows an Incident Purge deleted: the Purge kept which Incident they belonged to.
        $kept = DB::table('purge_audit_history')->whereIn('entity_id', array_values(array_unique(array_map(static fn (self $entry): string => $entry->entity_id, $missing))))->get(['entity_type', 'entity_id', 'incident_reference']);
        foreach ($missing as $entry) {
            $match = $kept->first(static fn (object $row): bool => $row->entity_type === $entry->entity_type->value && $row->entity_id === $entry->entity_id);
            $match === null || $found[$entry->sequence] = Scalar::string($match->incident_reference);
        }

        return $found;
    }

    protected function casts(): array
    {
        return ['entity_type' => AuditEntity::class, 'action' => AuditAction::class, 'occurred_at' => 'immutable_datetime', 'before' => 'array', 'after' => 'array'];
    }

    /** @return Builder<self> */
    public static function exportOf(Incident $incident, bool $descendants): Builder
    {
        return self::query()->forIncident($incident, $descendants)->with('author')->orderBy('sequence');
    }
}
