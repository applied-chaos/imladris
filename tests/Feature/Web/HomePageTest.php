<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Acted;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Web;

it('shows a person with no Role an empty list', function (): void {
    Incidents::create('Hidden');

    Web::as(Principal::factory()->create())->get('/')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Home')
        ->where('incidents', [])
        ->where('total', 0));
});

it('counts only what each Role may open on the same Incident', function (): void {
    $incident = Incidents::create('Ransomware');
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $stakeholder = Incidents::holding(Role::ReadOnlyStakeholder, $incident);
    $file = Acted::server('FILE-01', $investigator);
    Api::as($investigator)->post(Asserted::path($incident), Asserted::body($file))->assertCreated();
    Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();

    Web::as($investigator)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('total', 1)
        ->where('incidents.0.reference', $incident->reference)
        ->where('incidents.0.title', 'Ransomware')
        ->where('incidents.0.roles', ['investigator'])
        ->where('incidents.0.review', 1)
        ->where('incidents.0.open_investigations', 1));

    Web::as($stakeholder)->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('incidents.0.roles', ['read_only_stakeholder'])
        ->where('incidents.0.review', 1)
        ->where('incidents.0.open_investigations', null));
});

it('lists every Incident to an Administrator without a Role, with no investigation counts', function (): void {
    $first = Incidents::create('First');
    $second = Incidents::create('Second', $first);

    Web::as(Principal::factory()->admin()->create())->get('/')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('total', 2)
        ->has('incidents', 2)
        ->where('incidents.0.reference', $second->reference)
        ->where('incidents.0.roles', [])
        ->where('incidents.0.review', null)
        ->where('incidents.0.open_investigations', null));
});

it('caps the list and says how many there are in all', function (): void {
    $admin = Principal::factory()->admin()->create();
    foreach (range(1, 25) as $n) {
        Incidents::create("Incident {$n}");
    }

    Web::as($admin)->get('/')->assertInertia(fn (AssertableInertia $page) => $page->where('total', 25)->has('incidents', 20));
});
