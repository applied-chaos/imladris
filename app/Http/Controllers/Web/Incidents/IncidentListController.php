<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Incidents;

use App\Data\IncidentData;
use App\Data\IncidentRowData;
use App\Data\SettingsData;
use App\Http\Controllers\Controller;
use App\Incidents\IncidentMember;
use App\Incidents\IncidentPresenter;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Review\Reviews;
use App\Settings\SystemSettings;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class IncidentListController extends Controller
{
    public function __construct(private readonly IncidentPresenter $presenter, private readonly Reviews $reviews) {}

    public function __invoke(Request $request): Response
    {
        $principal = $this->principal($request);
        $memberships = IncidentMember::query()->where('principal_id', $principal->id)->with('incident')->get();
        $pairs = [];
        $byCode = [];
        foreach ($memberships as $membership) {
            $pairs[] = [$membership->incident, $membership->role];
            $byCode[$membership->incident->code] = $membership->incident;
        }
        $views = $this->presenter->present($pairs);
        usort($views, static fn (IncidentData $a, IncidentData $b): int => strcmp($b->code, $a->code));

        $leads = IncidentMember::query()->whereIn('incident_id', array_map(static fn (array $p): string => $p[0]->id, $pairs))
            ->where('role', Role::Lead)->with('principal')->get()->keyBy('incident_id');
        $proposed = $this->reviews->proposedCounts(array_map(static fn (array $p): string => $p[0]->id, $pairs));
        $incidents = array_map(static function (IncidentData $view) use ($byCode, $leads, $proposed): IncidentRowData {
            $incident = $byCode[$view->code];
            $closed = $view->status === IncidentStatus::Closed;

            return new IncidentRowData($view, $leads->get($incident->id)?->principal->username, $closed ? 0 : $proposed[$incident->id] ?? 0);
        }, $views);

        return Inertia::render('Incidents/Index', [
            'incidents' => $incidents,
            'defaults' => SettingsData::fromSettings(SystemSettings::current()),
        ]);
    }
}
