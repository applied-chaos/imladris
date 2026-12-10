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
use App\Http\Requests\AsOfRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AssertionPageController extends Controller
{
    private const int HISTORY_LIMIT = 200;

    #[RequiresCapability(Capability::AssertionRead)]
    public function __invoke(AsOfRequest $request, string $incident, string $assertion): Response
    {
        $on = $this->incident($request);
        $found = Assertion::inIncident($on, $assertion);
        $asOf = $request->asOf();

        $presenter = AssertionPresenter::for($this->principal($request));
        $view = $presenter->assertions([$found], $asOf)[0] ?? throw new NotFoundHttpException;
        $revisions = AssertionRevision::historyOf($found)->limit(self::HISTORY_LIMIT)->get();

        return Inertia::render('Assertions/Show', ['detail' => new AssertionDetailData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            $view,
            $presenter->revisions($revisions),
            $asOf?->toIso8601String(),
        )]);
    }
}
