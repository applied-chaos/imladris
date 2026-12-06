<?php

declare(strict_types=1);

use App\Incidents\Incident;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** The Lead and Analyst of an open INC-0001, with one Host; `close()` ends the Incident. */
function closedWebScene(): ObservationScene
{
    $scene = ObservationScene::make();
    $scene->record('host', ['name' => 'fs-01']);

    return $scene;
}

function closeWebIncident(ObservationScene $scene): void
{
    $version = Incident::query()->where('code', 'INC-0001')->firstOrFail()->version;
    $scene->lead->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => $version])->assertOk();
}

it('offers writers the write actions while the Incident is open', function (): void {
    closedWebScene();

    Web::asNamed('lead')->get('/incidents/INC-0001/observations')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_write', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/timeline')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_write', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $p) => $p->where('markings.can_edit', true)->where('markings.can_loosen', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/imports')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_push', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $p) => $p->where('members.can_manage', true)->where('members.can_mint_tokens', true));
});

it('drops every write flag once the Incident is closed but keeps exports, Reports and Status', function (): void {
    $scene = closedWebScene();
    Bundles::push($scene->analyst, Bundles::make([Bundles::host('h1', 'WS-01')]))->assertCreated();
    closeWebIncident($scene);

    Web::asNamed('lead')->get('/incidents/INC-0001/observations')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_write', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/observations/HO-001')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_write', false)->where('page.can_merge', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/timeline')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_write', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $p) => $p->where('markings.can_edit', false)->where('markings.can_loosen', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/imports')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_push', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/imports/IM-001')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_accept', false)->where('page.can_restore', false)->where('page.can_rollback', false)->where('page.can_rollback_dependents', false));
    Web::asNamed('lead')->get('/incidents/INC-0001/members')->assertInertia(fn (AssertableInertia $p) => $p->where('members.can_manage', false)->where('members.can_mint_tokens', false)->where('members.can_tokens', true));

    Web::asNamed('lead')->get('/incidents/INC-0001/exports')->assertInertia(fn (AssertableInertia $p) => $p->where('exports.can_bundle', true)->where('exports.closed', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/reports')->assertInertia(fn (AssertableInertia $p) => $p->where('list.can_generate', true));
    $scene->lead->post('/api/incidents/INC-0001/reports', [])->assertCreated();
    Web::asNamed('lead')->get('/incidents/INC-0001/reports/RP-001')->assertInertia(fn (AssertableInertia $p) => $p->where('page.can_generate', true)->where('page.can_approve', true));
    Web::asNamed('lead')->get('/incidents/INC-0001/status')->assertInertia(fn (AssertableInertia $p) => $p->where('status.can_change', true));
});

it('fills the Overview activity feed with coded records and leaves Citation rows out', function (): void {
    $scene = closedWebScene();
    ObservationScene::evidence();
    $scene->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'F', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    Web::asNamed('lead')->get('/incidents/INC-0001')->assertInertia(function (AssertableInertia $p): void {
        /** @param  Collection<int, array<string, mixed>>  $rows */
        $p->where('overview.activity', function (Collection $rows): bool {
            return $rows->isNotEmpty() && $rows->every(fn (array $r) => $r['code'] !== null || in_array($r['entity_type'], ['incidents', 'incident_members', 'agent_tokens'], true))
                && $rows->contains(fn (array $r) => $r['code'] === 'FD-001');
        });
    });
});

it('carries the Review State of a claim on its Overview feed row so Agent claims read Proposed', function (): void {
    $scene = closedWebScene();
    ObservationScene::evidence();
    $scene->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Agent view', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    Web::asNamed('lead')->get('/incidents/INC-0001')->assertInertia(function (AssertableInertia $p): void {
        /** @param  Collection<int, array<string, mixed>>  $rows */
        $p->where('overview.activity', fn (Collection $rows): bool => $rows->contains(fn (array $r): bool => $r['code'] === 'FD-001' && $r['review_state'] === 'proposed' && $r['author_kind'] === 'agent'));
    });
});
