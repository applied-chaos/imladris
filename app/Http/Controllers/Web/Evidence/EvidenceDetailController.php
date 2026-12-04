<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Data\EvidenceDetailPageData;
use App\Data\EvidenceMemberData;
use App\Evidence\Evidence;
use App\Evidence\EvidenceViews;
use App\Evidence\UploadPath;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\IncidentStatus;
use App\Incidents\Role;
use App\Models\PrincipalKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvidenceDetailController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code, string $evidence): Response
    {
        $principal = $this->principal($request);
        $access = $this->access($request);
        $item = Evidence::query()->where('incident_id', $access->incident->id)->where('code', $evidence)
            ->with(EvidenceViews::RELATIONS)->first() ?? throw new NotFoundHttpException('Evidence not found');
        $open = $access->incident->status !== IncidentStatus::Closed;
        $person = $principal->kind === PrincipalKind::Human;
        $lead = $person && $access->role === Role::Lead;

        return Inertia::render('Evidence/Show', [
            'page' => new EvidenceDetailPageData(
                EvidenceViews::for($access->incident, $principal, $access->role, [$item])[0],
                EvidenceViews::custody($item, $principal),
                $lead ? EvidenceMemberData::forIncident($access->incident) : [],
                $open && $access->role->atLeast(Role::Analyst),
                $open && $lead,
                UploadPath::threshold(),
            ),
        ]);
    }
}
