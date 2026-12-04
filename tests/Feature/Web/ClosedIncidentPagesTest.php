<?php

declare(strict_types=1);

use App\Incidents\Incident;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** The Lead and Analyst of an open INC-0001, with one Host; `close()` ends the Incident. */
function closedIncidentScene(): ObservationScene
{
    $scene = ObservationScene::make();
    $scene->record('host', ['name' => 'fs-01']);

    return $scene;
}

function closeIncident(ObservationScene $scene): void
{
    $version = Incident::query()->where('code', 'INC-0001')->firstOrFail()->version;
    $scene->lead->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();
}

it('offers writers the write actions while the Incident is open', function (): void {
    closedIncidentScene();

    Web::asNamed('lead')->get('/incidents/INC-0001/observations')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_write', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/timeline')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_write', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $p) => $p->where('markings.can_edit', true)->where('markings.can_loosen', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/imports')->assertInertia(fn (AssertableInertia $p) => $p->where('imports.can_push', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $p) => $p->where('members.can_manage', true)->where('members.can_mint_tokens', true));
});

it('drops every write flag once the Incident is closed but keeps exports, Reports and Status', function (): void {
    $scene = closedIncidentScene();
    closeIncident($scene);

    Web::asNamed('lead')->get('/incidents/INC-0001/observations')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_write', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/observations/HO-001')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_write', false)->where('page.can_merge', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/timeline')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_write', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $p) => $p->where('markings.can_edit', false)->where('markings.can_loosen', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/imports')->assertInertia(fn (AssertableInertia $p) => $p->where('imports.can_push', false)->where('imports.can_accept', false)->where('imports.can_restore', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $p) => $p->where('members.can_manage', false)->where('members.can_mint_tokens', false)->where('members.can_tokens', true));

    Web::asNamed('lead')->get('/incidents/INC-0001/exports')->assertInertia(fn (AssertableInertia $p) => $p->where('exports.can_bundle', true)->where('exports.closed', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/reports')->assertInertia(fn (AssertableInertia $p) => $p->where('reports.can_generate', true)->where('reports.can_approve', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/status')->assertInertia(fn (AssertableInertia $p) => $p->where('status.can_change', true));
});
