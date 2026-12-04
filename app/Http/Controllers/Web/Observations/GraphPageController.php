<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Observations;

use App\Data\ObservationChoiceData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Observations\Observation;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The graph explorer; the graph itself loads through the API so depth and filters change without a page visit. */
final class GraphPageController extends Controller
{
    #[RequiresRole(Role::Viewer)]
    public function __invoke(Request $request, string $code): Response
    {
        $live = Observation::query()->live()->where('incident_id', $this->access($request)->incident->id)->orderBy('position')->get();

        return Inertia::render('Observations/Graph', [
            'observations' => array_values($live->map(static fn (Observation $o): ObservationChoiceData => new ObservationChoiceData($o->code, $o->kind, $o->name))->all()),
            'root' => $request->string('root')->toString(),
        ]);
    }
}
