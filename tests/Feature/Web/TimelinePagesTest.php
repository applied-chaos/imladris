<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Web;

/** @return array{lead: Principal, analyst: Principal, viewer: Principal, outsider: Principal} */
function timelineWebScene(): array
{
    config(['broadcasting.default' => 'null']);
    $people = [];
    foreach (['lead', 'analyst', 'viewer', 'outsider'] as $name) {
        $people[$name] = Principal::factory()->create(['username' => $name]);
    }
    Api::as($people['lead'])->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
        ['username' => 'analyst', 'role' => Role::Analyst->value],
        ['username' => 'viewer', 'role' => Role::Viewer->value],
    ]])->assertCreated();
    Api::as($people['analyst'])->post('/api/incidents/INC-0001/events', ['description' => 'Logon to fs-fin-01', 'time' => '2026-11-28T02:25:48Z'])->assertCreated();
    Api::as($people['analyst'])->post('/api/incidents/INC-0001/events', ['description' => 'Task created', 'time' => '2026-11-28T03:00:00Z'])->assertCreated();

    return $people;
}

it('hides the Timeline pages from non-members', function (string $uri): void {
    Web::as(timelineWebScene()['outsider'])->get($uri)->assertNotFound();
})->with(['/incidents/INC-0001/timeline', '/incidents/INC-0001/timeline/export']);

it('renders the Timeline for a Viewer read-only, narrowed by the query string', function (): void {
    ['viewer' => $viewer] = timelineWebScene();

    Web::as($viewer)->get('/incidents/INC-0001/timeline?text=logon')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Timeline/Index')
        ->where('page.timeline.total', 2)
        ->where('page.timeline.matched', 1)
        ->where('page.timeline.events.0.description', 'Logon to fs-fin-01')
        ->where('page.filter.text', 'logon')
        ->where('page.can_write', false)
        ->where('incident.incident.code', 'INC-0001'));
});

it('lets an Analyst write on the Timeline page and lists saved filters', function (): void {
    ['analyst' => $analyst] = timelineWebScene();
    Api::as($analyst)->post('/api/incidents/INC-0001/timeline/filters', ['name' => 'Logons', 'filters' => ['text' => 'logon']])->assertCreated();

    Web::as($analyst)->get('/incidents/INC-0001/timeline')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.can_write', true)
        ->where('page.saved_filters.0.name', 'Logons')
        ->where('page.saved_filters.0.filters.text', 'logon'));
});

it('renders the export page with the filter, counts, default ceiling and past exports', function (): void {
    ['viewer' => $viewer] = timelineWebScene();
    Api::as($viewer)->post('/api/incidents/INC-0001/timeline/exports', ['format' => 'csv'])->assertStatus(202);

    Web::as($viewer)->get('/incidents/INC-0001/timeline/export?text=task')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Timeline/Export')
        ->where('page.total', 2)
        ->where('page.matched', 1)
        ->where('page.default_ceiling', 'AMBER')
        ->where('page.filter.text', 'task')
        ->where('page.exports.0.format', 'csv'));
});
