<?php

declare(strict_types=1);

namespace App\Actions;

use App\Citations\Citation;
use App\Citations\ClaimType;
use App\Data\ActionCountsData;
use App\Data\ActionTargetData;
use App\Data\CourseOfActionData;
use App\Data\CourseOfActionDetailData;
use App\Data\CourseOfActionListData;
use App\Filters\FilterException;
use App\Findings\CitationTarget;
use App\Findings\FindingCitation;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraphLoader;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\ObservationPresenter;
use App\Records\Markings;
use App\Support\Scalar;
use App\Tags\Tags;
use App\Text\Markdown;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\Date;

final class CourseOfActionViews
{
    public function __construct(
        private readonly SupportGraphLoader $loader,
        private readonly Supporter $supporter,
        private readonly ObservationPresenter $citations,
        private readonly Tags $tags,
    ) {}

    /** @throws FilterException when `$filter` is not valid */
    public function list(Incident $incident, ?ActionStatus $status, ?string $owner, string $filter = ''): CourseOfActionListData
    {
        $query = CourseOfAction::query()->where('incident_id', $incident->id);
        $counts = (clone $query)->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
        $count = static fn (ActionStatus $s): int => Scalar::int($counts[$s->value] ?? 0);
        $query->when($status !== null, static fn ($q) => $q->where('course_of_actions.status', $status))
            ->when($owner !== null, static fn ($q) => ActionFilters::ownedBy($q, (string) $owner));
        ActionFilters::registry()->apply($query, $filter);

        return new CourseOfActionListData(
            $this->summaries($incident, array_values($query->orderBy('position')->get()->all())),
            new ActionCountsData($count(ActionStatus::Planned) + $count(ActionStatus::InProgress) + $count(ActionStatus::Done) + $count(ActionStatus::Abandoned), $count(ActionStatus::Planned), $count(ActionStatus::InProgress), $count(ActionStatus::Done), $count(ActionStatus::Abandoned)),
        );
    }

    public function summary(Incident $incident, CourseOfAction $action): CourseOfActionData
    {
        return $this->summaries($incident, [$action])[0];
    }

    public function detail(Incident $incident, CourseOfAction $action, Principal $viewer): CourseOfActionDetailData
    {
        $citedBy = FindingCitation::query()->with('finding')->where('target_type', CitationTarget::CourseOfAction)->where('target_id', $action->id)->get()
            ->map(static fn (FindingCitation $l): string => $l->finding->code)->unique()->sort()->values()->all();
        $citedBy = array_values($citedBy);

        return new CourseOfActionDetailData(
            $this->summary($incident, $action),
            $this->citations->citations(ClaimType::CourseOfAction, [$action->id], $viewer)[$action->id] ?? [],
            $citedBy,
        );
    }

    /**
     * @param  list<CourseOfAction>  $actions
     * @return list<CourseOfActionData>
     */
    public function summaries(Incident $incident, array $actions): array
    {
        if ($actions === []) {
            return [];
        }
        EloquentCollection::make($actions)->load(['author', 'owner']);
        $ids = array_map(static fn (CourseOfAction $a): string => $a->id, $actions);
        $targets = [];
        foreach (CourseOfActionTarget::query()->with(['observation', 'reference'])->whereIn('course_of_action_id', $ids)->orderBy('created_at')->orderBy('id')->get() as $row) {
            $targets[$row->course_of_action_id][] = $row->observation !== null
                ? new ActionTargetData($row->relation, $row->observation->code, $row->observation->kind->value, $row->observation->name, false)
                : ($row->reference !== null ? new ActionTargetData($row->relation, $row->reference->external_id ?? $row->reference->code, $row->reference->kind->value, $row->reference->name, true) : null);
        }
        $counts = Citation::query()->whereIn('claim_id', $ids)->where('claim_type', ClaimType::CourseOfAction)
            ->selectRaw('claim_id, count(*) as n')->groupBy('claim_id')->pluck('n', 'claim_id');
        $graph = array_filter($actions, static fn (CourseOfAction $a): bool => $a->claimsAFact()) === [] ? null : $this->loader->load($incident, []);
        $marks = Markings::of($actions);
        $tags = $this->tags->forRecords($actions);
        $today = Date::now()->startOfDay();

        $rows = [];
        foreach ($actions as $action) {
            $cited = $counts[$action->id] ?? 0;
            assert(is_numeric($cited));
            $open = $action->status === ActionStatus::Planned || $action->status === ActionStatus::InProgress;
            $rows[] = new CourseOfActionData(
                $action->code,
                $action->name,
                $action->description,
                Markdown::toHtml($action->description),
                $action->status,
                $action->owner?->username,
                $action->due?->toDateString(),
                $action->done_at?->toIso8601ZuluString(),
                array_values(array_filter($targets[$action->id] ?? [])),
                $action->confidence,
                $action->review_state,
                $graph !== null && $action->claimsAFact() ? $this->supporter->evaluate($graph, new Node(NodeKind::CourseOfAction, $action->id))->state : null,
                $open && $action->due !== null && $action->due->lt($today),
                (int) $cited,
                $action->author->username,
                $action->author->kind,
                $action->created_at->toIso8601ZuluString(),
                $action->updated_at->toIso8601ZuluString(),
                $action->version,
                $marks[$action->id]->tlp,
                $marks[$action->id]->pap,
                $marks[$action->id]->tlpInherited,
                $marks[$action->id]->papInherited,
                $tags[$action->id] ?? [],
            );
        }

        return $rows;
    }
}
