<?php

declare(strict_types=1);

namespace App\Observations;

use App\Http\Api\ApiException;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Revisions\RevisionContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of Retractions. Retracting twice with the same reason and replacement returns the stored Retraction, so
 * a retry converges; a different second retraction is refused, because a Retraction is never edited.
 */
final class ObservationRetractions
{
    /** @return array{bool, Retraction} whether it was created now, and the Retraction */
    public function retract(Observation $observation, string $reason, ?Observation $replacement, RevisionContext $context): array
    {
        $existing = Retraction::query()->where('observation_id', $observation->id)->first();
        if ($existing !== null) {
            return [false, $this->sameAs($existing, $reason, $replacement)];
        }

        if ($replacement !== null) {
            $this->checkReplacement($observation, $replacement);
        }

        try {
            return [true, DB::transaction(fn (): Retraction => $this->store($observation, $reason, $replacement, $context))];
        } catch (UniqueConstraintViolationException) {
            $winner = Retraction::query()->where('observation_id', $observation->id)->firstOrFail();

            return [false, $this->sameAs($winner, $reason, $replacement)];
        }
    }

    private function sameAs(Retraction $existing, string $reason, ?Observation $replacement): Retraction
    {
        if ($existing->reason !== $reason || $existing->replaced_by_id !== $replacement?->id) {
            throw new ApiException(409, 'observation.already_retracted', 'This Observation is already retracted, and a Retraction cannot be changed.');
        }

        return $existing;
    }

    private function checkReplacement(Observation $observation, Observation $replacement): void
    {
        $problem = match (true) {
            $replacement->id === $observation->id => 'An Observation cannot replace itself.',
            $replacement->incident_id !== $observation->incident_id => 'The replacement must be an Observation of the same Incident.',
            Retraction::query()->where('observation_id', $replacement->id)->exists() => 'The replacement is itself retracted.',
            default => null,
        };
        if ($problem !== null) {
            throw new ApiException(422, 'validation.failed', $problem, ['replaced_by' => [$problem]]);
        }
    }

    private function store(Observation $observation, string $reason, ?Observation $replacement, RevisionContext $context): Retraction
    {
        $retraction = Retraction::query()->create([
            'incident_id' => $observation->incident_id,
            'observation_id' => $observation->id,
            'replaced_by_id' => $replacement?->id,
            'reason' => $reason,
            'retracted_by' => $context->author->id,
            'agent_run_id' => $context->agentRunId,
            'retracted_at' => Date::now(),
        ]);
        AuditTrail::append(AuditEntity::ObservationRetractions, $retraction->id, AuditAction::Created, $context->author->id, null, $retraction->refresh()->getAttributes());

        return $retraction;
    }
}
