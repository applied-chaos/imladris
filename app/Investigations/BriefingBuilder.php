<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Actions\Action;
use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionRevision;
use App\Actions\ActionVisibility;
use App\Agents\AgentRun;
use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Data\ActionData;
use App\Data\AgentRunData;
use App\Data\AssertionData;
use App\Data\BriefingData;
use App\Data\BriefingIncidentData;
use App\Data\BriefingPendingReviewData;
use App\Data\BriefingSupportData;
use App\Data\BriefingTimelineData;
use App\Data\EntityData;
use App\Data\OpenQuestionData;
use App\Entities\Entity;
use App\Evidence\EvidenceVisibility;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use App\Reviews\Disposition;
use App\Reviews\ReviewStatus;
use App\Reviews\SupportReferences;
use App\Timeline\Timeline;
use App\Timeline\TimelineFilter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Composes the Briefing of an Investigation: read-only, and only from what other parts of the system already present,
 * so it can never disagree with them. Make one per request.
 */
final class BriefingBuilder
{
    /** The Investigation's own Revisions shown; older ones are still in `/revisions`. */
    public const int HISTORY_LIMIT = 50;

    public const int ACTION_LIMIT = 50;

    public const int TIMELINE_LIMIT = 50;

    private function __construct(private readonly Principal $viewer) {}

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    public function build(Investigation $investigation, ?CarbonImmutable $asOf = null): BriefingData
    {
        $presenter = InvestigationPresenter::for($this->viewer);
        $investigation->loadMissing(['current.author', 'incident']);
        $data = $presenter->current([$investigation], $asOf)[0];
        $incident = $investigation->incident;
        $current = $asOf === null ? $investigation->current : $investigation->revisionAsOf($asOf);
        assert($current instanceof InvestigationRevision);
        $payload = $current->typed();
        $links = $investigation->links($asOf)->get();

        $entities = $presenter->entities($payload->entities)->unique('id')->values();
        $history = InvestigationRevision::query()->where('record_id', $investigation->id)->when($asOf !== null, static fn ($q) => $q->where('recorded_at', '<=', $asOf))->with('author')->orderByDesc('number')->limit(self::HISTORY_LIMIT)->get();
        $assertions = $this->assertions($presenter, $this->ids($links, InvestigationLinkKind::Assertion, 'assertion_id'), $asOf);
        $coverage = $this->assertions($presenter, $this->ids($links, InvestigationLinkKind::CoverageStateAssertion, 'assertion_id'), $asOf);

        return new BriefingData(
            Date::now()->toIso8601String(),
            $asOf?->toIso8601String(),
            new BriefingIncidentData($incident->id, $incident->reference, $incident->title, $incident->summary),
            $data,
            array_values($entities->map(static fn (Entity $entity): EntityData => EntityData::fromEntity($entity))->all()),
            $this->questions($investigation, $asOf),
            $this->runs($this->ids($links, InvestigationLinkKind::AgentRun, 'agent_run_id')),
            $assertions,
            $coverage,
            $this->support([...$assertions, ...$coverage], $incident, $asOf),
            $this->pendingReview([...$assertions, ...$coverage]),
            $this->actions($incident, array_values($entities->all()), $asOf),
            $this->timeline($incident, $payload, $asOf),
            $presenter->revisions($history),
        );
    }

    /**
     * @param  list<AssertionData>  $assertions
     * @return list<BriefingSupportData>
     */
    private function support(array $assertions, Incident $incident, ?CarbonImmutable $asOf): array
    {
        $found = SupportReferences::of($assertions, $asOf, EvidenceVisibility::of($this->viewer, $incident));

        return array_map(static fn (AssertionData $a): BriefingSupportData => new BriefingSupportData($a->reference, $found[$a->id]['observations'] ?? [], $found[$a->id]['items'] ?? [], $found[$a->id]['withheld'] ?? 0), $assertions);
    }

    /**
     * @param  list<AssertionData>  $assertions
     * @return list<BriefingPendingReviewData>
     */
    private function pendingReview(array $assertions): array
    {
        $waiting = array_filter($assertions, static fn (AssertionData $a): bool => $a->disposition !== Disposition::Withdrawn && ($a->review_status === ReviewStatus::Unreviewed || $a->review_status === ReviewStatus::Stale));

        return array_values(array_map(static fn (AssertionData $a): BriefingPendingReviewData => new BriefingPendingReviewData($a->reference, $a->disposition, $a->review_status), $waiting));
    }

    /**
     * @param  list<Entity>  $entities  the scope
     * @return list<ActionData> newest first, as many as `ACTION_LIMIT`
     */
    private function actions(Incident $incident, array $entities, ?CarbonImmutable $asOf): array
    {
        $ids = [];
        foreach ($entities as $entity) {
            array_push($ids, ...$entity->mergedIds());
        }
        $actions = ActionListing::query(ActionVisibility::of($this->viewer), $incident)
            ->whereIn('actions.id', DB::table('action_targets')->select('action_id')->whereIn('entity_id', $ids))
            ->when($asOf !== null, static fn ($q) => $q->where('actions.created_at', '<=', $asOf))
            ->reorder('actions.reference_number', 'desc')->limit(self::ACTION_LIMIT)->get();
        $presenter = ActionPresenter::for($this->viewer);
        if ($asOf === null) {
            return $presenter->current($actions);
        }
        $revisions = ActionRevision::query()->whereIn('record_id', $actions->modelKeys())->asOf($asOf)->with('author')->get()->keyBy('record_id');

        return array_values(array_filter(array_map(static fn (Action $action): ?ActionData => ($revision = $revisions->get($action->id)) === null ? null : $presenter->at($action, $revision), $actions->all())));
    }

    /** The Incident timeline for the Investigation's window, newest first; the timeline itself is the only reader of its kinds. */
    private function timeline(Incident $incident, InvestigationPayload $payload, ?CarbonImmutable $asOf): BriefingTimelineData
    {
        if (! Standing::of($this->viewer)->can(Capability::TimelineRead, $incident)) {
            return new BriefingTimelineData([], false, null, false);
        }
        $page = Timeline::for($this->viewer)->page($incident, new TimelineFilter(from: $payload->windowFrom, to: $payload->windowUntil, asOf: $asOf), null, PHP_INT_MAX);
        $items = array_slice(array_reverse($page->data), 0, self::TIMELINE_LIMIT);
        $oldest = $items === [] ? null : $items[array_key_last($items)]->time;
        $older = count($page->data) > count($items);

        return new BriefingTimelineData($items, $older, $older && $oldest !== null ? ($oldest->earliest ?? $oldest->latest) : null, $page->truncated);
    }

    /** @return list<OpenQuestionData> still-open ones first, each group in the order raised */
    private function questions(Investigation $investigation, ?CarbonImmutable $asOf): array
    {
        $questions = collect($asOf === null ? $investigation->openQuestions()->with('raisedBy')->get()->all() : OpenQuestion::asOf($investigation->id, $asOf));
        $open = fn (bool $isOpen): array => $questions->filter(static fn (OpenQuestion $q): bool => ($q->status === OpenQuestionStatus::Open) === $isOpen)->values()->all();

        return array_map(OpenQuestionData::fromQuestion(...), [...$open(true), ...$open(false)]);
    }

    /**
     * @param  list<string>  $ids
     * @return list<AgentRunData> oldest first
     */
    private function runs(array $ids): array
    {
        $runs = AgentRun::query()->whereIn('id', $ids)->with(['agent', 'incident'])->orderBy('opened_at')->orderBy('id')->get();

        return array_values($runs->map(static fn (AgentRun $run): AgentRunData => AgentRunData::fromRun($run))->all());
    }

    /**
     * @param  Collection<int, InvestigationLink>  $links
     * @return list<string> the target ids of the links of one kind, in the order they were linked
     */
    private function ids(Collection $links, InvestigationLinkKind $kind, string $column): array
    {
        $ids = [];
        foreach ($links as $link) {
            $id = $link->getAttribute($column);
            if ($link->kind === $kind && is_string($id)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    /**
     * @param  list<string>  $ids  in the order they were linked
     * @return list<AssertionData>
     */
    private function assertions(InvestigationPresenter $presenter, array $ids, ?CarbonImmutable $asOf): array
    {
        $found = Assertion::query()->whereIn('id', $ids)->with('incident')->get()->keyBy('id');
        $ordered = array_values(array_filter(array_map(static fn (string $id): ?Assertion => $found->get($id), $ids)));

        return AssertionPresenter::for($presenter->viewer())->assertions($ordered, $asOf);
    }
}
