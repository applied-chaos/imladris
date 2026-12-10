<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Assertions;

use App\Assertions\AssertionListing;
use App\Assertions\AssertionPresenter;
use App\Data\AssertionsListData;
use App\Data\IncidentData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Http\Requests\AssertionTypeRequest;
use App\Incidents\Capability;
use App\Incidents\Standing;
use Inertia\Inertia;
use Inertia\Response;

final class AssertionsListController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::AssertionRead)]
    public function __invoke(AssertionTypeRequest $request, string $incident): Response
    {
        $on = $this->incident($request);
        $type = $request->type();
        $found = AssertionListing::query($on, $type, null, null, null, null)->limit(self::LIMIT + 1)->get()->all();

        return Inertia::render('Assertions/Index', ['assertions' => new AssertionsListData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            AssertionPresenter::for($this->principal($request))->assertions(array_slice($found, 0, self::LIMIT)),
            count($found) > self::LIMIT,
            $type,
        )]);
    }
}
