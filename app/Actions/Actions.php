<?php

declare(strict_types=1);

namespace App\Actions;

use App\Entities\Entities;
use App\Entities\Entity;
use App\Http\Api\ApiException;
use App\Incidents\Incident;
use App\Observations\Observation;
use App\Observations\ObservationVisibility;
use App\Purges\Frozen;
use App\Revisions\RevisionContext;
use App\Revisions\Revisions;
use App\Revisions\StaleRevision;

/**
 * Recording and revising Actions. Stateless. Each write resolves references, then applies the rules: an Action targets at least
 * one Entity of the estate, its supporting Observations belong to the same Incident and are not retracted, `verified` needs
 * at least one of them, and a status only moves along `ActionStatus::next()`.
 */
final class Actions
{
    public function __construct(private readonly Revisions $revisions, private readonly Entities $entities) {}

    public function record(Incident $incident, ActionContent $content, ObservationVisibility $visibility, RevisionContext $context): Action
    {
        $payload = $this->payload($incident, $content, $visibility);

        return $this->revisions->create(Action::class, $payload, $context, ['incident_id' => $incident->id]);
    }

    /**
     * Throws `StaleRevision` when `$basedOn` is no longer current.
     *
     * @throws StaleRevision
     */
    public function revise(Action $action, ActionContent $content, string $basedOn, ObservationVisibility $visibility, RevisionContext $context): Action
    {
        if ($action->current_revision_id !== $basedOn) {
            throw new StaleRevision($action);
        }

        $current = $action->current;
        assert($current instanceof ActionRevision);
        $from = $current->typed()->status;
        if (! $from->canMoveTo($content->status)) {
            $allowed = implode(', ', array_map(static fn (ActionStatus $s): string => $s->value, $from->next()));
            $message = "An Action that is {$from->value} cannot become {$content->status->value}; it may become: {$allowed}.";
            throw new ApiException(422, 'action.invalid_transition', $message, ['status' => [$message]]);
        }

        $payload = $this->payload($action->incident, $content, $visibility);

        return $this->revisions->append($action, $payload, $basedOn, $context);
    }

    private function payload(Incident $incident, ActionContent $content, ObservationVisibility $visibility): ActionPayload
    {
        $targets = $this->targets($content->targetReferences);
        $supporting = $this->supporting($incident, $content->observationReferences, $visibility);
        if ($content->status === ActionStatus::Verified && $supporting === []) {
            $message = 'An Action is verified only with at least one supporting Observation that shows the result.';
            throw new ApiException(422, 'validation.failed', $message, ['supporting_observations' => [$message]]);
        }

        return new ActionPayload(
            $content->summary,
            $content->actor,
            $content->purpose,
            $content->status,
            $content->outcome,
            $content->earliest,
            $content->latest,
            $content->sourceTimestamp,
            $targets,
            $supporting,
        );
    }

    /**
     * @param  list<string>  $references
     * @return list<string> Entity ids, merged Entities replaced by the one they were merged into, without repeats
     */
    private function targets(array $references): array
    {
        $ids = [];
        $errors = [];
        foreach ($references as $index => $reference) {
            $entity = Entity::findByIdOrReference($reference);
            if ($entity === null) {
                $errors["targets.{$index}"] = ["No such Entity: {$reference}."];

                continue;
            }
            $ids[] = $this->entities->canonical($entity)->id;
        }
        if ($errors !== []) {
            throw new ApiException(422, 'validation.failed', 'A target Entity does not exist.', $errors);
        }

        return array_values(array_unique($ids));
    }

    /**
     * @param  list<string>  $references
     * @return list<string> Observation ids, without repeats
     */
    private function supporting(Incident $incident, array $references, ObservationVisibility $visibility): array
    {
        $ids = [];
        $errors = [];
        foreach ($references as $index => $reference) {
            $observation = $visibility->scope(Observation::query())->with('retraction')->where('observations.incident_id', $incident->id)->whereIdOrReference($reference)->first();
            if ($observation === null) {
                $errors["supporting_observations.{$index}"] = ["No such Observation in this Incident: {$reference}."];
            } elseif ($observation->retraction !== null) {
                $errors["supporting_observations.{$index}"] = ["{$observation->reference} has been retracted and cannot support an Action."];
            } elseif (Frozen::observation($observation)) {
                $errors["supporting_observations.{$index}"] = ["{$observation->reference} is purged or being purged and cannot support an Action."];
            } else {
                $ids[] = $observation->id;
            }
        }
        if ($errors !== []) {
            throw new ApiException(422, 'validation.failed', 'A supporting Observation cannot be used.', $errors);
        }

        return array_values(array_unique($ids));
    }
}
