<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Investigations;

use App\Data\IncidentData;
use App\Data\InvestigationListData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\InvestigationListRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Investigations\Investigation;
use App\Investigations\InvestigationPresenter;
use Inertia\Inertia;
use Inertia\Response;

final class InvestigationListController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::InvestigationRead)]
    public function __invoke(InvestigationListRequest $request, string $incident): Response
    {
        $on = $this->incident($request);
        $status = $request->status();
        $found = Investigation::listing($on, $status)->limit(self::LIMIT + 1)->get()->all();

        return Inertia::render('Investigations/Index', ['investigations' => new InvestigationListData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            InvestigationPresenter::for($this->principal($request))->current(array_slice($found, 0, self::LIMIT)),
            count($found) > self::LIMIT,
            $status,
        )]);
    }
}
