<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Investigations;

use App\Data\IncidentData;
use App\Data\InvestigationBriefingPageData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Investigations\BriefingBuilder;
use App\Investigations\Investigation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class InvestigationPageController extends Controller
{
    #[RequiresCapability(Capability::InvestigationRead)]
    public function __invoke(Request $request, string $incident, string $investigation): Response
    {
        $on = $this->incident($request);
        $found = Investigation::query()->with('incident')->where('incident_id', $on->id)->whereIdOrReference($investigation)->first() ?? throw new NotFoundHttpException;

        return Inertia::render('Investigations/Show', ['page' => new InvestigationBriefingPageData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            BriefingBuilder::for($this->principal($request))->build($found),
        )]);
    }
}
