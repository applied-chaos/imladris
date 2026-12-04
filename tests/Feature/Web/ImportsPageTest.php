<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Bundles;
use Tests\Support\Web;

use function Pest\Laravel\get;

/** @return array{lead: Principal, analyst: Principal, viewer: Principal, outsider: Principal} */
function importsScene(): array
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
    Bundles::push(Api::as($people['analyst']), Bundles::make([Bundles::host('h1', 'WS-01')]))->assertCreated();

    return $people;
}

it('sends guests to login and hides Imports from non-members', function (): void {
    ['outsider' => $outsider] = importsScene();

    get('/incidents/INC-0001/imports')->assertRedirect('/login');
    Web::as($outsider)->get('/incidents/INC-0001/imports')->assertNotFound();
    Web::as($outsider)->get('/incidents/INC-0001/imports/IM-001')->assertNotFound();
});

it('lists the Imports and offers actions by role', function (): void {
    ['lead' => $lead, 'analyst' => $analyst, 'viewer' => $viewer] = importsScene();

    Web::as($viewer)->get('/incidents/INC-0001/imports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Imports/Index')
        ->has('imports.imports', 1)
        ->where('imports.imports.0.code', 'IM-001')
        ->where('imports.selected', null)
        ->where('imports.can_push', false)->where('imports.can_accept', false)->where('imports.can_rollback', false));
    Web::as($analyst)->get('/incidents/INC-0001/imports/IM-001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('imports.selected.code', 'IM-001')
        ->where('imports.can_push', true)->where('imports.can_accept', true)->where('imports.can_rollback', true)->where('imports.can_restore', true));
    Web::as($lead)->get('/incidents/INC-0001/imports/IM-001')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('imports.can_rollback', true));
});

it('answers 404 for an unknown Import and 403 never applies to Viewer reads', function (): void {
    ['viewer' => $viewer] = importsScene();

    Web::as($viewer)->get('/incidents/INC-0001/imports/IM-009')->assertNotFound();
    Web::as($viewer)->get('/incidents/INC-0001/imports/IM-001')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->where('imports.selected.records', 1));
});
