<?php

declare(strict_types=1);

namespace App\Reviews;

use App\Assertions\Assertion;
use App\Assertions\AssertionRevision;
use App\Assertions\AssessmentRecord;
use App\Assertions\Confidence;
use App\Incidents\Incident;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\Retraction;
use App\Purges\PurgedSupport;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Derives Disposition, review status, support changes and Independent Support (ADR 0041: nothing is stored). The one place that
 * does, so lists, pages, the API, the review queue and later filters (state overview, timeline, search, reports) agree.
 *
 * A Purge behind an Assertion counts as a change like a Retraction, so a Review that predates it is stale.
 *
 * Disposition is the decision of the Assertion's latest Review, whichever Revision it judged; withdrawn overrides. Status is
 * unreviewed with no Review, stale when the latest Review judged an earlier Revision or a Retraction, Clock-skew Correction
 * or refutation behind the Revision came after it, else reviewed. A Revision is evaluated as of `$asOf` (now when null).
 *
 * Built per request; never keep one in a singleton (SkewLookup caches).
 */
final class ReviewStates
{
    private readonly SkewLookup $skew;

    public function __construct()
    {
        $this->skew = new SkewLookup;
    }

    /**
     * @param  iterable<AssertionRevision>  $revisions  the Revision of each Assertion to evaluate (the current one, or the one in force at `$asOf`)
     * @return array<string, ReviewState> by Assertion id
     */
    public function of(iterable $revisions, ?CarbonImmutable $asOf = null): array
    {
        $evaluated = [];
        foreach ($revisions as $revision) {
            $evaluated[$revision->record_id] = $revision;
        }
        if ($evaluated === []) {
            return [];
        }

        $chains = SupportChain::walk(array_values(array_map(static fn (AssertionRevision $r): string => $r->id, $evaluated)));
        $observationIds = [];
        $assertionIds = array_keys($evaluated);
        foreach ($chains as $chain) {
            $observationIds += $chain->observations;
            foreach ($chain->revisions as $reached) {
                $assertionIds[] = $reached['assertion_id'];
            }
            array_push($assertionIds, ...array_values(array_filter($chain->via)));
        }
        $observationIds = array_keys($observationIds);

        $latest = $this->latestReviews(array_values(array_unique($assertionIds)), $asOf);
        $retractions = Retraction::query()->with('observation')->whereIn('observation_id', $observationIds)
            ->when($asOf !== null, static fn ($q) => $q->where('retracted_at', '<=', $asOf))->get()->keyBy('observation_id');
        $observations = Observation::query()->with(['citations', 'links.entity'])->whereIn('id', $observationIds)->get()->keyBy('id');
        $objects = $this->objectsBehind($observationIds);
        $confidence = $this->confidence($evaluated, $asOf);
        $references = Assertion::query()->whereIn('id', $assertionIds)->get()->mapWithKeys(static fn (Assertion $a): array => [$a->id => $a->reference])->all();

        $purged = PurgedSupport::among($observationIds, $asOf);
        $retracted = [];
        foreach ($retractions as $observationId => $retraction) {
            $retracted[(string) $observationId] = true;
        }
        foreach ($purged as $observationId => $points) {
            if (array_any($points, static fn ($point): bool => $point->contentGone)) {
                $retracted[$observationId] = true;
            }
        }

        $states = [];
        foreach ($evaluated as $assertionId => $revision) {
            $chain = $chains[$revision->id];
            $changes = [];
            foreach (array_keys($chain->observations) as $observationId) {
                $via = isset($chain->via[$observationId]) ? ($references[$chain->via[$observationId]] ?? null) : null;
                $retraction = $retractions->get($observationId);
                if ($retraction !== null) {
                    $changes[] = new SupportChange(SupportChangeKind::Retraction, $retraction->retracted_at, $retraction->observation->reference, $via, $retraction->reason);
                }
                foreach ($purged[$observationId] ?? [] as $point) {
                    $changes[] = new SupportChange(SupportChangeKind::Purge, $point->at, $point->reference, $via, "Support purged: {$point->reason}");
                }
                $observation = $observations->get($observationId);
                $correction = $observation === null ? null : $this->skew->for($observation)->correction;
                if ($observation !== null && $correction !== null && ($asOf === null || $correction->updated_at <= $asOf)) {
                    $changes[] = new SupportChange(SupportChangeKind::ClockSkew, CarbonImmutable::instance($correction->updated_at), $correction->sourceReference(), $via, "Clock-skew correction of {$correction->offset_seconds} seconds applies to {$observation->reference}: {$correction->rationale}");
                }
                $removed = $observation === null ? null : $this->skew->removedFor($observation);
                if ($observation !== null && $removed?->deleted_at !== null && ($asOf === null || $removed->deleted_at <= $asOf)) {
                    $changes[] = new SupportChange(SupportChangeKind::ClockSkew, CarbonImmutable::instance($removed->deleted_at), $removed->sourceReference(), $via, "Clock-skew correction of {$removed->offset_seconds} seconds no longer applies to {$observation->reference}: it was removed.");
                }
            }
            foreach ($chain->revisions as $reached) {
                $review = $latest[$reached['assertion_id']] ?? null;
                if ($review !== null && $review->decision === ReviewDecision::Refute) {
                    $changes[] = new SupportChange(SupportChangeKind::Refutation, $review->recorded_at, $references[$reached['assertion_id']] ?? '', null, $review->rationale);
                }
            }
            usort($changes, static fn (SupportChange $a, SupportChange $b): int => $a->at <=> $b->at ?: strcmp($a->reference, $b->reference));

            $states[$assertionId] = $this->state($revision, $latest[$assertionId] ?? null, $changes, $chain, $retracted, $objects, $confidence[$revision->id] ?? null);
        }

        return $states;
    }

    /**
     * The state of every Assertion of the Incident. The reusable seam for anything that filters Assertions by Disposition or review
     * status: take `assertionIds()` and `whereIn('id', ...)` your own Assertion query.
     *
     * @return array<string, ReviewState> by Assertion id
     */
    public function forIncident(Incident $incident, ?CarbonImmutable $asOf = null): array
    {
        $ids = Assertion::query()->where('incident_id', $incident->id)->pluck('id')->all();
        $query = AssertionRevision::query()->whereIn('record_id', $ids);
        if ($asOf === null) {
            $query->whereIn('assertion_revisions.id', Assertion::query()->where('incident_id', $incident->id)->select('current_revision_id'));
        } else {
            $query->asOf($asOf);
        }

        return $this->of($query->get(), $asOf);
    }

    /**
     * Ids of the Incident's Assertions with this Disposition and/or review status (null leaves that out), in no particular order.
     *
     * @return list<string>
     */
    public function assertionIds(Incident $incident, ?Disposition $disposition = null, ?ReviewStatus $status = null, ?CarbonImmutable $asOf = null): array
    {
        $ids = [];
        foreach ($this->forIncident($incident, $asOf) as $id => $state) {
            if (($disposition === null || $state->holds($disposition)) && ($status === null || $state->status === $status)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /** @return list<string> ids of the Incident's Assertions a Reviewer should look at (ReviewState::needsReview) */
    public function needingReview(Incident $incident): array
    {
        return array_keys(array_filter($this->forIncident($incident), static fn (ReviewState $state): bool => $state->needsReview()));
    }

    /**
     * @param  list<SupportChange>  $changes
     * @param  array<string, true>  $retractions  keyed by the id of each retracted or content-purged Observation
     * @param  array<string, list<string>>  $objects
     */
    private function state(AssertionRevision $revision, ?Review $latest, array $changes, SupportChain $chain, array $retractions, array $objects, ?Confidence $confidence): ReviewState
    {
        $disposition = $revision->typed()->withdrawn ? Disposition::Withdrawn : ($latest?->decision->disposition() ?? Disposition::Proposed);

        $status = match (true) {
            $latest === null => ReviewStatus::Unreviewed,
            $latest->assertion_revision_id !== $revision->id => ReviewStatus::Stale,
            array_any($changes, static fn (SupportChange $c): bool => $c->at > $latest->recorded_at) => ReviewStatus::Stale,
            default => ReviewStatus::Reviewed,
        };

        $supporting = array_values(array_filter($chain->supportingObservationIds(), static fn (string $id): bool => ! isset($retractions[$id])));
        $distinct = [];
        foreach ($supporting as $observationId) {
            foreach ($objects[$observationId] ?? [] as $objectId) {
                $distinct[$objectId] = true;
            }
        }

        return new ReviewState($disposition, $status, $latest, $latest?->assertion_revision_id === $revision->id, $changes, new IndependentSupport(count($distinct), count($supporting), $confidence === Confidence::High && count($distinct) <= 1));
    }

    /**
     * @param  list<string>  $assertionIds
     * @return array<string, Review> the latest Review of each Assertion that has one
     */
    private function latestReviews(array $assertionIds, ?CarbonImmutable $asOf): array
    {
        $latest = [];
        $reviews = Review::query()->with(['supersededBy', 'reviewer'])->whereIn('assertion_id', $assertionIds)
            ->when($asOf !== null, static fn ($q) => $q->where('recorded_at', '<=', $asOf))->orderBy('recorded_at')->orderBy('id')->get();
        foreach ($reviews as $review) {
            $latest[$review->assertion_id] = $review;
        }

        return $latest;
    }

    /**
     * @param  list<string>  $observationIds
     * @return array<string, list<string>> the Evidence Object each citation rests on, counting a Derived Item as its root original
     */
    private function objectsBehind(array $observationIds): array
    {
        if ($observationIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($observationIds), '?'));
        /** @var list<object{observation_id: string, object_id: string}> $rows */
        $rows = DB::select(<<<SQL
            with recursive roots(observation_id, item_id, object_id, source_id) as (
                select oe.observation_id, i.id, i.evidence_object_id, i.derived_from_evidence_item_id
                from observation_evidence oe join evidence_items i on i.id = oe.evidence_item_id
                where oe.observation_id in ({$placeholders})
              union all
                select r.observation_id, s.id, s.evidence_object_id, s.derived_from_evidence_item_id
                from roots r join evidence_items s on s.id = r.source_id
            )
            select distinct observation_id, object_id from roots where source_id is null and object_id is not null
            SQL, $observationIds);

        $by = [];
        foreach ($rows as $row) {
            $by[$row->observation_id][] = $row->object_id;
        }

        return $by;
    }

    /**
     * @param  array<string, AssertionRevision>  $evaluated
     * @return array<string, Confidence> by Revision id: the latest Assessment of that Revision
     */
    private function confidence(array $evaluated, ?CarbonImmutable $asOf): array
    {
        $by = [];
        $assessments = AssessmentRecord::query()->whereIn('assertion_revision_id', array_map(static fn (AssertionRevision $r): string => $r->id, $evaluated))
            ->when($asOf !== null, static fn ($q) => $q->where('recorded_at', '<=', $asOf))->orderBy('recorded_at')->orderBy('id')->get();
        foreach ($assessments as $assessment) {
            $by[$assessment->assertion_revision_id] = $assessment->confidence;
        }

        return $by;
    }
}
