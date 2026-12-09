<?php

declare(strict_types=1);

namespace App\Assertions;

use App\Data\AssertionData;
use App\Data\AssertionEntityData;
use App\Data\AssertionLinkData;
use App\Data\AssertionRevisionData;
use App\Data\AssertionTimeData;
use App\Data\AssessmentData;
use App\Data\IndependentSupportData;
use App\Data\MitreTechniqueData;
use App\Data\ReviewData;
use App\Data\SupportChangeData;
use App\Entities\Entities;
use App\Entities\Entity;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Models\Principal;
use App\Observations\Observation;
use App\Observations\ObservationVisibility;
use App\Ocsf\Vendor;
use App\Reviews\Review;
use App\Reviews\ReviewStates;
use App\Vulnerabilities\VulnerabilityInstance;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Turns Assertions and Revisions into their API shapes for one viewer, loading every Observation, target Revision, Entity and
 * Assessment a batch needs in a few queries. Built per request (`for`); never keep one in a singleton.
 */
final class AssertionPresenter
{
    private function __construct(
        private readonly Entities $entities,
        private readonly ObservationVisibility $visibility,
        private readonly Standing $standing,
    ) {}

    public static function for(Principal $principal): self
    {
        return new self(app(Entities::class), ObservationVisibility::of($principal), Standing::of($principal));
    }

    /**
     * Each Assertion as of `$asOf` (the current Revision when null); one that had not been recorded by then is left out.
     *
     * @param  iterable<Assertion>  $assertions
     * @return list<AssertionData>
     */
    public function assertions(iterable $assertions, ?CarbonImmutable $asOf = null): array
    {
        $heads = [];
        foreach ($assertions as $assertion) {
            $heads[$assertion->id] = $assertion;
        }
        if ($heads === []) {
            return [];
        }
        $ids = array_keys($heads);

        $query = AssertionRevision::query()->whereIn('record_id', $ids)->with('author');
        $asOf === null ? $query->whereIn('assertion_revisions.id', array_map(static fn (Assertion $a): string => (string) $a->current_revision_id, $heads)) : $query->asOf($asOf);
        /** @var array<string, AssertionRevision> $revisions */
        $revisions = $query->get()->keyBy('record_id')->all();

        $views = $this->revisionViews(array_values($revisions));
        $states = (new ReviewStates)->of($revisions, $asOf);
        /** @var array<string, int> $numbers */
        $numbers = AssertionRevision::query()->whereIn('record_id', $ids)->pluck('number', 'id')->all();
        $proposers = AssertionRevision::query()->whereIn('record_id', $ids)->where('number', 1)->with('author')->get()->keyBy('record_id');
        $assessmentQuery = AssessmentRecord::query()->whereIn('assertion_id', $ids)->with('author')->orderBy('recorded_at');
        $asOf === null || $assessmentQuery->where('recorded_at', '<=', $asOf);
        $assessments = $assessmentQuery->get()->groupBy('assertion_id');

        $data = [];
        foreach ($heads as $id => $head) {
            $revision = $revisions[$id] ?? null;
            if ($revision === null) {
                continue;
            }
            $all = [];
            foreach ($assessments->get($id) ?? [] as $a) {
                $all[] = new AssessmentData($a->id, $a->assertion_revision_id, $numbers[$a->assertion_revision_id], $a->confidence, $a->rationale, $a->method, $a->author->username, $a->agent_run_id, $a->recorded_at->toIso8601String());
            }
            $latest = null;
            $byAuthor = [];
            foreach ($all as $candidate) {
                if ($candidate->revision_id === $revision->id) {
                    $latest = $candidate;
                    $byAuthor[$candidate->assessed_by] = $candidate;
                }
            }
            $view = $views[$revision->id];
            $state = $states[$id];
            $review = $state->latest;

            $data[] = new AssertionData(
                $head->id,
                $head->reference,
                $head->incident_id,
                $head->incident->reference,
                $proposers->get($id)?->author->username ?? '',
                ! $revision->typed()->isSupported(),
                $revision->id === $head->current_revision_id,
                $view,
                $latest,
                $all,
                array_values($byAuthor),
                $state->disposition,
                $state->status,
                $review === null ? null : self::reviewData($review, $numbers[$review->assertion_revision_id]),
                array_map(static fn ($c): SupportChangeData => new SupportChangeData($c->kind, $c->at->toIso8601String(), $c->reference, $c->via, $c->detail, $state->changedSinceReview($c)), $state->changes),
                new IndependentSupportData($state->support->evidenceObjects, $state->support->supportingObservations, $state->support->singleSource),
                $head->created_at->toIso8601String(),
            );
        }

        return $data;
    }

    /**
     * @param  list<Review>  $reviews  with `reviewer` and `supersededBy` loaded
     * @return list<ReviewData>
     */
    public static function reviews(array $reviews): array
    {
        /** @var array<string, int> $numbers */
        $numbers = AssertionRevision::query()->whereIn('id', array_map(static fn (Review $r): string => $r->assertion_revision_id, $reviews))->pluck('number', 'id')->all();

        return array_map(static fn (Review $r): ReviewData => self::reviewData($r, $numbers[$r->assertion_revision_id]), $reviews);
    }

    private static function reviewData(Review $review, int $revisionNumber): ReviewData
    {
        return new ReviewData($review->id, $review->assertion_revision_id, $revisionNumber, $review->decision, $review->rationale, $review->reviewer->username, $review->supersededBy?->reference, $review->recorded_at->toIso8601String());
    }

    /**
     * @param  iterable<AssertionRevision>  $revisions  with `author` loaded
     * @return list<AssertionRevisionData>
     */
    public function revisions(iterable $revisions): array
    {
        $list = [];
        foreach ($revisions as $revision) {
            $list[] = $revision;
        }

        return array_values($this->revisionViews($list));
    }

    /**
     * @param  list<AssertionRevision>  $revisions
     * @return array<string, AssertionRevisionData> by Revision id
     */
    private function revisionViews(array $revisions): array
    {
        $payloads = [];
        $observationIds = [];
        $targetRevisionIds = [];
        $entityIds = [];
        $instanceIds = [];
        foreach ($revisions as $revision) {
            $payload = $payloads[$revision->id] = $revision->typed();
            foreach ($payload->links as $link) {
                $link->observationId === null || $observationIds[$link->observationId] = true;
                $link->revisionId === null || $targetRevisionIds[$link->revisionId] = true;
            }
            foreach ([$payload->subject, $payload->object] as $ref) {
                if ($ref?->kind === SubjectKind::Entity) {
                    $entityIds[$ref->id] = true;
                } elseif ($ref !== null) {
                    $instanceIds[$ref->id] = true;
                }
            }
        }

        $observations = Observation::query()->whereIn('id', array_keys($observationIds))->with(['incident', 'citations.item'])->get()->keyBy('id');
        $targets = AssertionRevision::query()->whereIn('id', array_keys($targetRevisionIds))->get()->keyBy('id');
        $targetHeads = Assertion::query()->whereIn('id', $targets->pluck('record_id')->unique()->all())->get()->keyBy('id');
        $entities = Entity::query()->whereIn('id', array_keys($entityIds))->get()->mapWithKeys(fn (Entity $e): array => [$e->id => $this->entities->canonical($e)->load('current')]);

        $instances = VulnerabilityInstance::query()->whereIn('id', array_keys($instanceIds))->with(['vulnerability', 'entity'])->get()->keyBy('id');

        $views = [];
        foreach ($revisions as $revision) {
            $payload = $payloads[$revision->id];
            $views[$revision->id] = new AssertionRevisionData(
                $revision->id,
                $revision->number,
                $revision->recorded_at->toIso8601String(),
                $revision->author->username,
                $revision->agent_run_id,
                $revision->reason,
                $payload->type,
                $payload->typeSchemaVersion,
                $payload->statement,
                $payload->details,
                $this->entity($payload->subject, $entities, $instances),
                $this->entity($payload->object, $entities, $instances),
                new AssertionTimeData($payload->occurred->earliest?->toIso8601String(), $payload->occurred->latest?->toIso8601String()),
                array_map(static fn (string $id): MitreTechniqueData => new MitreTechniqueData($id, MitreTechniques::name($id)), $payload->mitreTechniques),
                $payload->withdrawn,
                array_map(fn (AssertionLink $link): AssertionLinkData => $this->link($link, $observations, $targets, $targetHeads), $payload->links),
            );
        }

        return $views;
    }

    /**
     * @param  Collection<string, Entity>  $entities  the Entity each stored id means today, by stored id
     * @param  Collection<string, VulnerabilityInstance>  $instances
     */
    private function entity(?SubjectRef $ref, Collection $entities, Collection $instances): ?AssertionEntityData
    {
        if ($ref === null) {
            return null;
        }
        if ($ref->kind === SubjectKind::VulnerabilityInstance) {
            $instance = $instances->get($ref->id);
            $host = $instance === null ? null : $this->entities->canonical($instance->entity)->load('current');

            return $instance === null || $host === null || $host->current === null
                ? null
                : new AssertionEntityData($ref->kind, $instance->id, $instance->reference, $instance->vulnerability->identifier.' on '.$host->current->typed()->name);
        }
        $entity = $entities->get($ref->id);
        $current = $entity?->current;

        return $entity === null || $current === null ? null : new AssertionEntityData($ref->kind, $entity->id, $entity->reference, $current->typed()->name);
    }

    /**
     * @param  Collection<string, Observation>  $observations
     * @param  Collection<string, AssertionRevision>  $targets
     * @param  Collection<string, Assertion>  $targetHeads
     */
    private function link(AssertionLink $link, Collection $observations, Collection $targets, Collection $targetHeads): AssertionLinkData
    {
        if ($link->observationId !== null) {
            $observation = $observations->get($link->observationId);
            assert($observation instanceof Observation);
            $readable = $this->standing->can(Capability::ObservationRead, $observation->incident) && $this->visibility->mayReadContent($observation);
            $class = $observation->class_uid === null ? null : Vendor::class($observation->class_uid);

            return new AssertionLinkData($link->relation, LinkTargetKind::Observation, $observation->id, $observation->reference, null, null, null, null, $readable ? ($observation->summary ?? $class?->caption) : null, ! $readable);
        }

        $revision = $targets->get((string) $link->revisionId);
        $head = $revision === null ? null : $targetHeads->get($revision->record_id);
        assert($revision instanceof AssertionRevision && $head instanceof Assertion);
        $payload = $revision->typed();

        return new AssertionLinkData($link->relation, LinkTargetKind::Assertion, $head->id, $head->reference, $revision->id, $revision->number, $head->current_revision_id === $revision->id, $payload->type, $payload->statement, false);
    }
}
