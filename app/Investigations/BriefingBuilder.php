<?php

declare(strict_types=1);

namespace App\Investigations;

use App\Actions\ActionListing;
use App\Actions\ActionPresenter;
use App\Actions\ActionVisibility;
use App\Agents\AgentRun;
use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Data\ActionData;
use App\Data\AgentRunData;
use App\Data\AssertionData;
use App\Data\BriefingData;
use App\Data\BriefingIncidentData;
use App\Data\EntityData;
use App\Data\OpenQuestionData;
use App\Entities\Entity;
use App\Incidents\Incident;
use App\Models\Principal;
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

    private function __construct(private readonly Principal $viewer) {}

    public static function for(Principal $viewer): self
    {
        return new self($viewer);
    }

    public function build(Investigation $investigation): BriefingData
    {
        $presenter = InvestigationPresenter::for($this->viewer);
        $investigation->loadMissing(['current.author', 'incident']);
        $data = $presenter->current([$investigation])[0];
        $incident = $investigation->incident;
        $current = $investigation->current;
        assert($current instanceof InvestigationRevision);
        $links = $investigation->links()->get();

        $entities = $presenter->entities($current->typed()->entities)->unique('id')->values();
        $history = InvestigationRevision::query()->where('record_id', $investigation->id)->with('author')->orderByDesc('number')->limit(self::HISTORY_LIMIT)->get();

        return new BriefingData(
            Date::now()->toIso8601String(),
            new BriefingIncidentData($incident->id, $incident->reference, $incident->title, $incident->summary),
            $data,
            array_values($entities->map(static fn (Entity $entity): EntityData => EntityData::fromEntity($entity))->all()),
            $this->questions($investigation),
            $this->runs($this->ids($links, InvestigationLinkKind::AgentRun, 'agent_run_id')),
            $this->assertions($presenter, $this->ids($links, InvestigationLinkKind::Assertion, 'assertion_id')),
            $this->assertions($presenter, $this->ids($links, InvestigationLinkKind::CoverageStateAssertion, 'assertion_id')),
            $this->actions($incident, array_values($entities->all())),
            $presenter->revisions($history),
        );
    }

    /**
     * @param  list<Entity>  $entities  the scope
     * @return list<ActionData> newest first, as many as `ACTION_LIMIT`
     */
    private function actions(Incident $incident, array $entities): array
    {
        $ids = [];
        foreach ($entities as $entity) {
            array_push($ids, ...$entity->mergedIds());
        }
        $actions = ActionListing::query(ActionVisibility::of($this->viewer), $incident)
            ->whereIn('actions.id', DB::table('action_targets')->select('action_id')->whereIn('entity_id', $ids))
            ->reorder('actions.reference_number', 'desc')->limit(self::ACTION_LIMIT)->get();

        return ActionPresenter::for($this->viewer)->current($actions);
    }

    /** @return list<OpenQuestionData> still-open ones first, each group in the order raised */
    private function questions(Investigation $investigation): array
    {
        $questions = $investigation->openQuestions()->with('raisedBy')->get();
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
    private function assertions(InvestigationPresenter $presenter, array $ids): array
    {
        $found = Assertion::query()->whereIn('id', $ids)->with('incident')->get()->keyBy('id');
        $ordered = array_values(array_filter(array_map(static fn (string $id): ?Assertion => $found->get($id), $ids)));

        return AssertionPresenter::for($presenter->viewer())->assertions($ordered);
    }
}
