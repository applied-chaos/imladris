<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Assertions;

use App\Assertions\Assertion;
use App\Assertions\AssertionPresenter;
use App\Assertions\AssertionType;
use App\Data\AssertionsListData;
use App\Data\IncidentData;
use App\Http\Access\RequiresCapability;
use App\Http\Controllers\Controller;
use App\Incidents\Capability;
use App\Incidents\Standing;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

final class AssertionsListController extends Controller
{
    private const int LIMIT = 200;

    #[RequiresCapability(Capability::AssertionRead)]
    public function __invoke(Request $request, string $incident): Response
    {
        $request->validate(['type' => ['sometimes', Rule::enum(AssertionType::class)]]);
        $on = $this->incident($request);
        $type = $request->filled('type') ? AssertionType::from($request->string('type')->toString()) : null;
        $query = Assertion::query()->with('incident')->where('incident_id', $on->id)->orderBy('reference_number')->limit(self::LIMIT + 1);
        $type === null || $query->where('type', $type->value);
        $found = $query->get()->all();

        return Inertia::render('Assertions/Index', ['assertions' => new AssertionsListData(
            IncidentData::fromIncident($on->loadMissing('parent'), Standing::of($this->principal($request))),
            AssertionPresenter::for($this->principal($request))->assertions(array_slice($found, 0, self::LIMIT)),
            count($found) > self::LIMIT,
            $type,
        )]);
    }
}
