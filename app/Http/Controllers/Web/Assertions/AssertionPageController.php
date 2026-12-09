<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Assertions;

use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Assertions\AssertionRevision;
use App\Data\AssertionDetailData;
use App\Data\IncidentData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AssertionPageController extends Controller
{
    private const int HISTORY_LIMIT = 200;

    #[RequiresCapability(Capability::AssertionRead)]
    public function __invoke(Request $request, string $incident, string $assertion): Response
    {
        $request->validate(['as_of' => ['sometimes', 'date']]);
        $on = $this->incident($request);
        $found = Assertion::query()->with('incident')->where('incident_id', $on->id)->whereIdOrReference($assertion)->first() ?? throw new NotFoundHttpException;
        $asOf = $request->filled('as_of') ? CarbonImmutable::parse($request->string('as_of')->toString(), 'UTC') : null;

        $presenter = AssertionPresenter::for($this->principal($request));
        $view = $presenter->assertions([$found], $asOf)[0] ?? throw new NotFoundHttpException;
        $revisions = AssertionRevision::query()->where('record_id', $found->id)->with('author')->orderByDesc('number')->limit(self::HISTORY_LIMIT)->get();

        return Inertia::render('Assertions/Show', ['detail' => new AssertionDetailData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            $view,
            $presenter->revisions($revisions),
            $asOf?->toIso8601String(),
        )]);
    }
}
