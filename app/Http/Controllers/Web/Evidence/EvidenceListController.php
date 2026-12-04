<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Data\EvidenceListPageData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceViews;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EvidenceListController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $access = $this->access($request);
        $items = EvidenceViews::for($access->incident, $this->principal($request), $access->role, Evidence::query()
            ->where('incident_id', $access->incident->id)->with(EvidenceViews::RELATIONS)
            ->orderByDesc('created_at')->orderByDesc('code')->get());

        return Inertia::render('Evidence/Index', [
            'page' => new EvidenceListPageData($items, $access->role->atLeast(Role::Analyst) && $access->incident->status !== IncidentStatus::Closed),
        ]);
    }
}
