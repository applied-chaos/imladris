<?php

declare(strict_types=1);

namespace App\Observations;

use App\Data\ObservationData;
use App\Entities\Entity;
use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use Illuminate\Database\Eloquent\Builder;

/** The queries behind every Observation list (an Incident's, an Evidence Item's, an Entity's), always through `ObservationVisibility`. */
final class ObservationListing
{
    /**
     * @param  Builder<Observation>|null  $within
     * @return Builder<Observation>
     */
    public static function query(ObservationVisibility $visibility, ?Incident $incident = null, ?EvidenceItem $evidence = null, ?Entity $entity = null, ?int $classUid = null, ?Builder $within = null): Builder
    {
        $query = $visibility->scope($within ?? Observation::query())->with(ObservationData::RELATIONS)->orderBy('observations.reference_number');
        $incident === null || $query->where('observations.incident_id', $incident->id);
        $classUid === null || $query->where('observations.class_uid', $classUid);
        $evidence === null || $query->whereIn('observations.id', ObservationEvidence::query()->select('observation_id')->where('evidence_item_id', $evidence->id));
        if ($entity !== null) {
            // Merging collapses redirects to one hop (ADR 0047), so the Entities that mean `$entity` are it and those merged into it.
            $ids = Entity::query()->where('merged_into', $entity->id)->pluck('id')->push($entity->id);
            $query->whereIn('observations.id', ObservationEntity::query()->select('observation_id')->whereIn('entity_id', $ids));
        }

        return $query;
    }
}
