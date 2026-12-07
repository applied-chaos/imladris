<?php

declare(strict_types=1);

use Inertia\Testing\AssertableInertia;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

use function Pest\Laravel\get;

/** A supported Finding FD-001 citing EV-001, and a proposed one by the Agent. */
function claimsScene(): ObservationScene
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Initial access via VPN', 'narrative' => 'Spray then login.', 'confidence' => 85, 'citations' => [['target' => 'EV-001', 'locator' => 'lines 1-2']]])->assertCreated();
    $s->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Staging archive created', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    return $s;
}

it('sends guests to the login page for the claims pages', function (string $uri): void {
    claimsScene();

    get($uri)->assertRedirect('/login');
})->with(['/incidents/INC-0001/findings', '/incidents/INC-0001/findings/FD-001', '/incidents/INC-0001/review', '/incidents/INC-0001/observations/HO-001/verdicts/new']);

it('hides the claims pages from non-members with 404', function (string $uri): void {
    claimsScene();

    Web::as(Web::named('outsider'))->get($uri)->assertNotFound();
})->with(['/incidents/INC-0001/findings', '/incidents/INC-0001/findings/FD-001', '/incidents/INC-0001/review', '/incidents/INC-0001/observations/HO-001/verdicts/new']);

it('lists Findings with counts for a Viewer', function (): void {
    claimsScene();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Findings/Index')
        ->where('page.list.counts.all', 2)
        ->where('page.list.counts.supported', 2)
        ->has('page.list.items', 2)
        ->where('incident.incident.your_role', 'viewer'));
});

it('shows a Finding with support, markings, creation time and history', function (): void {
    claimsScene();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings/FD-001')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Findings/Show')
        ->where('page.finding.code', 'FD-001')
        ->where('page.finding.state', 'supported')
        ->where('page.finding.tlp', 'AMBER')
        ->where('page.finding.pap', 'AMBER')
        ->has('page.finding.created_at')
        ->where('page.finding.support.tree.children.0.code', 'EV-001')
        ->where('page.history.0.summary', 'Citation of EV-001 added (supports)')
        ->where('page.history.1.summary', 'Finding stated')
        ->where('page.history.1.author', 'analyst'));
});

it('words a changed Finding and a withdrawn Citation in its history', function (): void {
    $s = claimsScene();
    $s->analyst->patch('/api/incidents/INC-0001/findings/FD-001', ['version' => 1, 'statement' => 'Initial access via the VPN'])->assertOk();
    $citationId = Json::string($s->viewer->get('/api/incidents/INC-0001/findings/FD-001'), 'citations.0.id');
    $s->analyst->delete('/api/incidents/INC-0001/findings/FD-001/citations/'.$citationId.'?version=1')->assertNoContent();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings/FD-001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.history.0.summary', 'Citation of EV-001 withdrawn')
        ->where('page.history.1.summary', 'Finding edited')
        ->has('page.history', 4));
});

it('answers 404 for an unknown Finding', function (): void {
    claimsScene();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/findings/FD-099')->assertNotFound();
});

it('shows the review queue to a Viewer with the proposed claims', function (): void {
    claimsScene();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/review')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Review/Index')
        ->where('queue.counts.all', 1)
        ->where('queue.items.0.code', 'FD-002')
        ->where('queue.items.0.author', 'agent:triage-bot')
        ->where('queue.agents.0.name', 'agent:triage-bot')
        ->where('incident.counts.review', 1));
});

it('lets Analysts add a Verdict but not Viewers', function (): void {
    $s = claimsScene();
    $s->record('host', ['name' => 'fs-fin-01']);

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/observations/HO-001/verdicts/new')->assertForbidden();
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/observations/HO-001/verdicts/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Claims/AddVerdict')
        ->where('target.code', 'HO-001')
        ->where('target.name', 'fs-fin-01')
        ->where('target.kind', 'host'));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/observations/HO-099/verdicts/new')->assertNotFound();
});

it('opens the sample-of link page for a File only', function (): void {
    $s = ObservationScene::make();
    $s->record('file', ['name' => 'dropper.exe', 'sha256' => str_repeat('a', 64)]);

    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/observations/FI-001/reference-links/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Claims/AddReferenceLink')
        ->where('target.code', 'FI-001'));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/observations/HO-001/reference-links/new')->assertNotFound();
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/observations/FI-001/reference-links/new')->assertForbidden();
});
