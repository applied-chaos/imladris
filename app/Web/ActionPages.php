<?php

declare(strict_types=1);

namespace App\Web;

use App\Actions\ActionRelation;
use App\Actions\CourseOfActions;
use App\Actions\CourseOfActionViews;
use App\Data\ActionFormPageData;
use App\Data\ActionListPageData;
use App\Data\ActionPageData;
use App\Data\ActionTargetData;
use App\Data\CourseOfActionListData;
use App\Filters\FilterException;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentMember;
use App\Models\Principal;
use App\Models\PrincipalKind;
use App\Observations\Observation;

/** The Course of Action pages' data, built from the services the API controller uses. */
final class ActionPages
{
    public function __construct(private readonly CourseOfActions $actions, private readonly CourseOfActionViews $views) {}

    public function list(IncidentAccess $access, Principal $viewer, string $filter, Paging $paging): ActionListPageData
    {
        $error = null;
        try {
            $list = $this->views->list($access->incident, null, null, $filter);
        } catch (FilterException $e) {
            $error = $e->getMessage();
            $list = new CourseOfActionListData([], $this->views->list($access->incident, null, null)->counts);
        }
        $page = $paging->slice($list->items);

        return new ActionListPageData(new CourseOfActionListData($page['rows'], $list->counts), $filter, $error, Capabilities::of($access, $viewer)->write(), $page['total'], $page['offset'], $paging->limit);
    }

    public function show(IncidentAccess $access, Principal $viewer, string $code): ActionPageData
    {
        $action = $this->actions->find($access->incident, $code);

        return new ActionPageData($this->views->detail($access->incident, $action, $viewer), Capabilities::of($access, $viewer)->write());
    }

    /** `$target` and `$relation` come from the link on a Host, User Account or Exposure page; an unknown or unfit one is ignored. */
    public function form(IncidentAccess $access, Principal $viewer, ?string $code, ?string $target, ?string $relation): ActionFormPageData
    {
        $detail = $code === null ? null : $this->views->detail($access->incident, $this->actions->find($access->incident, $code), $viewer);

        return new ActionFormPageData($detail, $this->owners($access), $code === null ? $this->prefill($access, $target, $relation) : null, $viewer->kind === PrincipalKind::Agent);
    }

    /** @return list<string> */
    private function owners(IncidentAccess $access): array
    {
        $names = IncidentMember::query()->with('principal')->where('incident_id', $access->incident->id)->get()
            ->filter(static fn (IncidentMember $m): bool => $m->principal->kind === PrincipalKind::Human)
            ->map(static fn (IncidentMember $m): string => $m->principal->username)->sort()->values()->all();

        return array_values($names);
    }

    private function prefill(IncidentAccess $access, ?string $target, ?string $relation): ?ActionTargetData
    {
        $way = ActionRelation::tryFrom($relation ?? '') ?? ActionRelation::Remediates;
        $found = $target === null ? null : Observation::query()->live()->where('incident_id', $access->incident->id)->where('code', $target)->first();
        if ($found === null || ! in_array($found->kind, $way->observationKinds(), true)) {
            return null;
        }

        return new ActionTargetData($way, $found->code, $found->kind->value, $found->name, false);
    }
}
