<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Web;

/** @return array{lead: Principal, analyst: Principal, viewer: Principal, outsider: Principal, admin: Principal} */
function lifecycleScene(): array
{
    config(['broadcasting.default' => 'null']);
    $people = [];
    foreach (['lead', 'analyst', 'viewer', 'outsider'] as $name) {
        $people[$name] = Principal::factory()->create(['username' => $name]);
    }
    $people['admin'] = Principal::factory()->admin()->create(['username' => 'admin']);
    Api::as($people['lead'])->post('/api/incidents', ['title' => 'Finance intrusion', 'members' => [
        ['username' => 'analyst', 'role' => Role::Analyst->value],
        ['username' => 'viewer', 'role' => Role::Viewer->value],
    ]])->assertCreated();

    return $people;
}

it('hides the lifecycle pages from non-members and Admins', function (string $uri): void {
    ['outsider' => $outsider, 'admin' => $admin] = lifecycleScene();

    Web::as($outsider)->get($uri)->assertNotFound();
    Web::as($admin)->get($uri)->assertNotFound();
})->with(['/incidents/INC-0001/status', '/incidents/INC-0001/reports']);

it('shows the status history newest first, parsed from the status Events, and who may change it', function (): void {
    ['lead' => $lead, 'viewer' => $viewer] = lifecycleScene();
    $version = Api::as($lead)->get('/api/incidents/INC-0001')->json('version');
    Api::as($lead)->post('/api/incidents/INC-0001/status', ['status' => 'contained', 'version' => $version, 'reason' => 'Isolated'])->assertOk();

    Web::as($lead)->get('/incidents/INC-0001/status')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Lifecycle/Status')
        ->where('status.can_change', true)
        ->where('status.default_years', 2)
        ->where('status.allowed_years', [1, 2, 3, 5])
        ->has('status.history', 1)
        ->where('status.history.0.from', 'open')
        ->where('status.history.0.to', 'contained')
        ->where('status.history.0.reason', 'Isolated')
        ->where('status.history.0.by', 'lead')
        ->where('incident.incident.status', 'contained'));

    Web::as($viewer)->get('/incidents/INC-0001/status')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->where('status.can_change', false));
});

it('lists Reports with what the caller may do', function (): void {
    ['lead' => $lead, 'analyst' => $analyst, 'viewer' => $viewer] = lifecycleScene();

    Web::as($lead)->get('/incidents/INC-0001/reports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Lifecycle/Report')
        ->where('reports.report', null)
        ->has('reports.reports', 0)
        ->where('reports.can_generate', true)
        ->where('reports.can_approve', true)
        ->where('reports.default_ceiling', 'AMBER')
        ->where('reports.ceilings', ['CLEAR', 'GREEN', 'AMBER', 'AMBER+STRICT', 'RED']));

    Api::as($lead)->post('/api/incidents/INC-0001/reports', [])->assertCreated();
    Api::as($lead)->post('/api/incidents/INC-0001/reports', [])->assertCreated();

    Web::as($analyst)->get('/incidents/INC-0001/reports')->assertInertia(fn (AssertableInertia $page) => $page
        ->has('reports.reports', 2)
        ->where('reports.report.code', 'RP-002')
        ->where('reports.can_generate', true)
        ->where('reports.can_approve', false));
    Web::as($viewer)->get('/incidents/INC-0001/reports/RP-001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reports.report.code', 'RP-001')
        ->where('reports.can_generate', false)
        ->where('reports.can_export', true));
    Web::as($viewer)->get('/incidents/INC-0001/reports/RP-009')->assertNotFound();
});

it('shows the retention console to Admins only, with Evidence bytes', function (): void {
    ['lead' => $lead, 'admin' => $admin] = lifecycleScene();

    Web::as($lead)->get('/admin/retention')->assertForbidden();
    Web::as($admin)->get('/admin/retention')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Lifecycle/Retention')
        ->where('overview.default_years', 2)
        ->has('overview.closed', 0));
});

it('renders Report markdown on the server and escapes raw HTML', function (): void {
    ['lead' => $lead] = lifecycleScene();
    Incident::query()->where('code', 'INC-0001')->update(['summary' => 'Found **bad** <script>alert(1)</script>']);
    Api::as($lead)->post('/api/incidents/INC-0001/reports', [])->assertCreated();

    Web::as($lead)->get('/incidents/INC-0001/reports')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('reports.report.content.summary', fn (string $raw): bool => str_contains($raw, '<script>'))
        ->where('reports.html.summary_html', fn (string $html): bool => str_contains($html, '<strong>bad</strong>')
            && str_contains($html, '&lt;script&gt;') && ! str_contains($html, '<script>'))
        ->has('reports.html.statements'));
});
