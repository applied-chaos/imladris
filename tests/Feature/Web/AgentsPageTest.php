<?php

declare(strict_types=1);

use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Web;

it('lists Agents for an Administrator', function (): void {
    Agents::create('triage-bot');
    $admin = Principal::factory()->admin()->create();

    Web::as($admin)->get('/settings/agents')->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->component('Settings/Agents')->has('agents', 1)->where('agents.0.username', 'triage-bot')->where('agents.0.active_tokens', 0),
    );
});

it('keeps the page to Administrators and never serves it to an Agent', function (): void {
    Web::as(Principal::factory()->create())->get('/settings/agents')->assertForbidden();
    Web::as(Agents::create())->get('/settings/agents')->assertRedirect('/login');
});

it('shows each Agent\'s default track, which an Administrator sets through the API the page calls', function (): void {
    $agent = Agents::create('edr-bot');
    $admin = Principal::factory()->admin()->create();
    Api::as($admin)->patch("/api/v1/agents/{$agent->id}", ['default_track' => 'defender'])->assertOk();

    Web::as($admin)->get('/settings/agents')->assertInertia(
        fn (AssertableInertia $page) => $page->where('agents.0.default_track', 'defender'),
    );
});
