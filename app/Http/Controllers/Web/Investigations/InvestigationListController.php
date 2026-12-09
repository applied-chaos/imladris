<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Investigations;

use App\Data\IncidentData;
use App\Data\InvestigationListData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use App\Investigations\Investigation;
use App\Investigations\InvestigationPresenter;
use App\Investigations\InvestigationStatus;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class InvestigationListController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::InvestigationRead)]
    public function __invoke(Request $request, string $incident): Response
    {
        $request->validate(['status' => ['sometimes', Rule::enum(InvestigationStatus::class)]]);
        $on = $this->incident($request);
        $status = $request->filled('status') ? InvestigationStatus::from($request->string('status')->toString()) : null;
        $query = Investigation::query()->select('investigations.*')->with(['current.author', 'incident'])
            ->join('investigation_revisions as current_revision', 'current_revision.id', '=', 'investigations.current_revision_id')
            ->where('investigations.incident_id', $on->id)->orderBy('investigations.reference_number')->limit(self::LIMIT + 1);
        $status === null || $query->whereRaw("current_revision.payload->>'status' = ?", [$status->value]);
        $found = $query->get()->all();

        return Inertia::render('Investigations/Index', ['investigations' => new InvestigationListData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            InvestigationPresenter::for($this->principal($request))->current(array_slice($found, 0, self::LIMIT)),
            count($found) > self::LIMIT,
            $status,
        )]);
    }
}
