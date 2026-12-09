<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Evidence;

use App\Data\EvidenceItemData;
use App\Data\EvidenceListData;
use App\Data\IncidentData;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceVisibility;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class EvidenceListController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::EvidenceReadDerived)]
    public function __invoke(Request $request, string $incident): Response
    {
        $on = $this->incident($request);
        $visibility = EvidenceVisibility::of($this->principal($request), $on);
        $items = $visibility->scope(EvidenceItem::query())->where('incident_id', $on->id)->with(['incident', 'registrar', 'object', 'derivedFrom'])
            ->orderBy('reference_number')->limit(self::LIMIT + 1)->get()->all();

        return Inertia::render('Evidence/Index', ['evidence' => new EvidenceListData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            array_map(static fn (EvidenceItem $item): EvidenceItemData => EvidenceItemData::forViewing($item, $visibility), array_slice($items, 0, self::LIMIT)),
            count($items) > self::LIMIT,
        )]);
    }
}
