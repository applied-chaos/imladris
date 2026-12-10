<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Investigations;

use App\Data\IncidentData;
use App\Data\InvestigationBriefingPageData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\AsOfRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Investigations\BriefingBuilder;
use App\Investigations\Investigation;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class InvestigationPageController extends Controller
{
    #[RequiresCapability(Capability::InvestigationRead)]
    public function __invoke(AsOfRequest $request, string $incident, string $investigation): Response
    {
        $on = $this->incident($request);
        $found = Investigation::inIncident($on, $investigation);
        $at = $request->asOf();
        $at === null || $found->revisionAsOf($at) !== null || throw new NotFoundHttpException;

        return Inertia::render('Investigations/Show', ['page' => new InvestigationBriefingPageData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            BriefingBuilder::for($this->principal($request))->build($found, $at),
        )]);
    }
}
