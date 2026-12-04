<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Observations;

use App\Data\ObservationChoiceData;
use App\Http\Access\RequiresRole;
use App\Http\Controllers\Controller;
use App\Incidents\Role;
use App\Observations\Observation;
use App\Observations\Observations;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The Merge flow for one Observation (the one that absorbs); people only, like the API. */
final class ObservationMergeController extends Controller
{
    #[RequiresRole(Role::Analyst, human: true)]
    public function __invoke(Request $request, string $code, string $observation, Observations $observations): Response
    {
        $access = $this->access($request);
        $subject = $observations->find($access->incident, $observation);
        $others = Observation::query()->live()->where('incident_id', $access->incident->id)->where('kind', $subject->kind)->whereKeyNot($subject->id)->orderBy('position')->get();

        return Inertia::render('Observations/Merge', [
            'subject' => new ObservationChoiceData($subject->code, $subject->kind, $subject->name),
            'candidates' => array_values($others->map(static fn (Observation $o): ObservationChoiceData => new ObservationChoiceData($o->code, $o->kind, $o->name))->all()),
            'absorb' => $request->string('absorb')->toString(),
        ]);
    }
}
