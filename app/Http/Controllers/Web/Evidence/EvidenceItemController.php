<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Data\EvidenceDetailData;
use App\Data\EvidenceItemData;
use App\Data\IncidentData;
use App\Data\ObservationData;
use App\Data\ObservationPage;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceVisibility;
use App\Http\Access\RequiresCapability;
use App\Http\Api\CursorPage;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Observations\ClockSkew\SkewLookup;
use App\Observations\Observation;
use App\Observations\ObservationListing;
use App\Observations\ObservationVisibility;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class EvidenceItemController extends Controller
{
    #[RequiresCapability(Capability::EvidenceReadDerived)]
    public function __invoke(Request $request, string $incident, string $evidence): Response
    {
        $on = $this->incident($request);
        $visibility = EvidenceVisibility::of($this->principal($request), $on);
        $item = $visibility->scope(EvidenceItem::query())->where('incident_id', $on->id)->whereIdOrReference($evidence)->first() ?? throw new NotFoundHttpException;

        $viewing = ObservationVisibility::of($this->principal($request));
        $skew = new SkewLookup;
        $page = CursorPage::of(
            ObservationListing::query($viewing, $on, $item),
            $request,
            fn (Observation $o): ObservationData => ObservationData::forViewing($o, $viewing, false, $skew),
        );

        return Inertia::render('Evidence/Show', [
            'detail' => new EvidenceDetailData(
                IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
                EvidenceItemData::forViewing($item, $visibility),
            ),
            'observations' => new ObservationPage($page['data'], $page['next_cursor']),
        ]);
    }
}
