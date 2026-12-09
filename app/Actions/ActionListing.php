<?php

declare(strict_types=1);

namespace App\Actions;

use App\Entities\Entity;
use App\Incidents\Incident;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** The query behind every Action list (an Incident's, an Entity's), always through `ActionVisibility`. */
final class ActionListing
{
    /**
     * By reference, with the filters that were given.
     *
     * @return Builder<Action>
     */
    public static function query(ActionVisibility $visibility, ?Incident $incident = null, ?Entity $entity = null, ?ActionStatus $status = null, ?ActionPurpose $purpose = null): Builder
    {
        $query = $visibility->scope(Action::query())->select('actions.*')->with(['current.author', 'incident'])
            ->join('action_revisions as current_revision', 'current_revision.id', '=', 'actions.current_revision_id')
            ->orderBy('actions.reference_number');
        $incident === null || $query->where('actions.incident_id', $incident->id);
        $status === null || $query->whereRaw("current_revision.payload->>'status' = ?", [$status->value]);
        $purpose === null || $query->whereRaw("current_revision.payload->>'purpose' = ?", [$purpose->value]);
        if ($entity !== null) {
            // Merging collapses redirects to one hop (ADR 0047), so the Entities that mean `$entity` are it and those merged into it.
            $ids = Entity::query()->where('merged_into', $entity->id)->pluck('id')->push($entity->id)->all();
            $query->whereIn('actions.id', DB::table('action_targets')->select('action_id')->whereIn('entity_id', $ids));
        }

        return $query;
    }
}
