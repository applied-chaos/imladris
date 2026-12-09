<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Observed;
use Tests\Support\Web;

it('lists the Observations that cite an Evidence Item on its page', function (): void {
    $incident = Incidents::create();
    $cited = Observed::evidence($incident);
    $other = Observed::evidence($incident, "unrelated\n");
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $api->post(Observed::path($incident), Observed::body($cited))->assertCreated();
    $api->post(Observed::path($incident), Observed::body($other, ['event' => Observed::authentication('root')]))->assertCreated();

    Web::as($investigator)->get("/incidents/{$incident->reference}/evidence/{$cited->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/Show')
        ->has('observations.data', 1)
        ->where('observations.data.0.class_name', 'Authentication')
        ->where('observations.data.0.incident_reference', $incident->reference)
        ->where('observations.data.0.evidence.0.evidence_reference', $cited->reference)
        ->where('observations.data.0.event', null)
        ->where('observations.next_cursor', null));
});

it('lists the Observations about an Entity on its page, only from Incidents the viewer can read', function (): void {
    $mine = Incidents::create();
    $theirs = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $mine);
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $investigator);
    Api::as($investigator)->post(Observed::path($mine), Observed::body(Observed::evidence($mine), ['entities' => [['entity' => $web->reference, 'role' => 'target']]]))->assertCreated();
    Api::as(Incidents::holding(Role::Investigator, $theirs))->post(Observed::path($theirs), Observed::body(Observed::evidence($theirs), ['entities' => [['entity' => $web->reference]]]))->assertCreated();

    Web::as($investigator)->get("/entities/{$web->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Entities/Show')
        ->has('observations.data', 1)
        ->where('observations.data.0.incident_reference', $mine->reference)
        ->where('observations.data.0.entities.0.role', 'target'));
});
