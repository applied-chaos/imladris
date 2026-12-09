<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Assertions\Assertion;
use App\Assertions\AssertionRefusal;
use App\Assertions\AssertionRefused;
use App\Records\AuditAction;
use App\Records\AuditEntity;
use App\Records\AuditTrail;
use App\Revisions\RevisionContext;
use App\Revisions\StaleRevision;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The one writer of Reviews. Stateless: safe as a shared instance under Octane. The `assertion.review` Capability is checked by the
 * route; this also refuses Agents outright, so no Role Grant an Agent might somehow hold can let it review (ADR 0043). People may
 * review their own Assertions.
 */
final class Reviews
{
    /**
     * Review the Revision `$basedOn`, which must still be current. Repeating the latest Review exactly (same Reviewer, Revision,
     * decision, rationale and superseding Assertion) returns it and writes nothing.
     *
     * @throws StaleRevision
     * @throws AssertionRefused when the author is an Agent or the Assertion is withdrawn
     */
    public function record(Assertion $assertion, string $basedOn, ReviewDecision $decision, string $rationale, ?Assertion $supersededBy, RevisionContext $context): Review
    {
        if (($decision === ReviewDecision::Supersede) !== ($supersededBy !== null)) {
            throw new \LogicException('A supersede names its replacement, and only a supersede does.');
        }
        if ($context->author->isAgent()) {
            throw new AssertionRefused(AssertionRefusal::AgentCannotReview);
        }

        return DB::transaction(function () use ($assertion, $basedOn, $decision, $rationale, $supersededBy, $context): Review {
            $locked = Assertion::query()->whereKey($assertion->id)->lockForUpdate()->firstOrFail();
            if ($locked->current_revision_id !== $basedOn) {
                throw new StaleRevision($locked);
            }
            if ($locked->withdrawn) {
                throw new AssertionRefused(AssertionRefusal::Withdrawn);
            }

            $previous = Review::query()->where('assertion_id', $locked->id)->orderByDesc('recorded_at')->orderByDesc('id')->first();
            if ($previous !== null && $previous->assertion_revision_id === $basedOn && $previous->reviewer_id === $context->author->id && $previous->decision === $decision
                && $previous->rationale === $rationale && $previous->superseded_by_id === $supersededBy?->id) {
                return $previous;
            }

            $review = Review::query()->create([
                'assertion_id' => $locked->id,
                'assertion_revision_id' => $basedOn,
                'decision' => $decision,
                'rationale' => $rationale,
                'superseded_by_id' => $supersededBy?->id,
                'reviewer_id' => $context->author->id,
                'recorded_at' => Date::now(),
            ]);
            AuditTrail::append(AuditEntity::Reviews, $review->id, AuditAction::Created, $context->author->id, null, [
                'assertion_id' => $locked->id,
                'assertion_revision_id' => $basedOn,
                'decision' => $decision->value,
                'rationale' => $rationale,
                'superseded_by_id' => $supersededBy?->id,
            ]);

            return $review;
        });
    }
}
