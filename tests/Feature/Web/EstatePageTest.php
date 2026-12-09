<?php

declare(strict_types=1);

use App\Incidents\Role;
use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Stated;
use Tests\Support\Web;

it('renders the Estate overview with current values, pending proposals and the filters asked for', function (): void {
    $incident = Incidents::create();
    $person = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($person);
    $host = Asserted::host($person);
    Stated::accepted($incident, $api, $host, 'compromise', 'investigated_no_evidence');
    [$pending] = Stated::propose($incident, $api, $host, 'coverage', 'in_progress');

    Web::as($person)->get('/estate?compromise=investigated_no_evidence&pending=1')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Estate/Overview')
            ->has('rows', 1)
            ->where('rows.0.entity.reference', $host->reference)
            ->where('rows.0.states.0.value', 'investigated_no_evidence')
            ->where('rows.0.states.1.value', 'unknown')
            ->where('rows.0.states.3.value', 'unknown')
            ->where('rows.0.states.3.pending.0.reference', $pending)
            ->where('filters.pending', true)
            ->where('filters.values.compromise', 'investigated_no_evidence')
            ->where('filters.values.coverage', '')
            ->where('next_cursor', null),
    );
    Web::as($person)->get('/estate?compromise=contained')->assertSessionHasErrors('compromise');
});

it('is for people who can read Entities', function (): void {
    Web::as(Principal::factory()->create())->get('/estate')->assertForbidden();
});
