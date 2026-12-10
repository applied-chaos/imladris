<?php

declare(strict_types=1);

use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Agents;
use Tests\Support\Purged;
use Tests\Support\Web;

it('lists Purges for an Administrator', function (): void {
    $world = Purged::world();
    $admin = Principal::factory()->admin()->create();
    Purged::purge($admin, $world->observation->reference, 'Wrong laptop');

    Web::as($admin)->get('/settings/purges')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Settings/Purges')->has('purges', 1)
            ->where('purges.0.subject_reference', $world->observation->reference)->where('purges.0.complete', true)->where('purges.0.reason', 'Wrong laptop'),
    );
});

it('keeps the page to Administrators and never serves it to an Agent', function (): void {
    Web::as(Principal::factory()->create())->get('/settings/purges')->assertForbidden();
    Web::as(Agents::create())->get('/settings/purges')->assertRedirect('/login');
});
