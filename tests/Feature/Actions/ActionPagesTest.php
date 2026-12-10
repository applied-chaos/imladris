<?php

declare(strict_types=1);

use App\Incidents\Role;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Acted;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Web;

it('lists an Incident’s Actions on its workspace for Roles that read them, and not for others', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $web = Acted::server('WEB-03', $investigator);
    Api::as($investigator)->post(Acted::path($incident), Acted::body($web))->assertCreated();

    Web::as($investigator)->get("/incidents/{$incident->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Workspace')
        ->has('actions.data', 1)
        ->where('actions.data.0.summary', 'Isolate WEB-03 from the network')
        ->where('actions.data.0.targets.0.reference', $web->reference)
        ->where('actions.next_cursor', null));
    Web::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get("/incidents/{$incident->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Incidents/Workspace')
        ->where('actions', null));
});

it('lists the Actions on an Entity page, only from Incidents the viewer can read', function (): void {
    $mine = Incidents::create();
    $theirs = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $mine);
    $web = Acted::server('WEB-03', $investigator);
    Api::as($investigator)->post(Acted::path($mine), Acted::body($web, ['summary' => 'mine']))->assertCreated();
    Api::as(Incidents::holding(Role::BlueTeamOperator, $theirs))->post(Acted::path($theirs), Acted::body($web, ['summary' => 'theirs']))->assertCreated();

    Web::as($investigator)->get("/entities/{$web->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Entities/Show')
        ->has('actions.data', 1)
        ->where('actions.data.0.summary', 'mine')
        ->where('actions.data.0.incident_reference', $mine->reference));
});
