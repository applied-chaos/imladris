<?php

declare(strict_types=1);

use App\Models\Principal;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** @return array{scene: ObservationScene, host: string, ip: string} */
function markingsScene(): array
{
    $scene = ObservationScene::make();
    $host = $scene->record('host', ['name' => 'fs-01']);
    $ip = $scene->record('ip_address', ['address' => '203.0.113.9']);
    $scene->analyst->put("/api/incidents/INC-0001/records/{$host}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk();

    return ['scene' => $scene, 'host' => $host, 'ip' => $ip];
}

it('answers whether each marking is the record\'s own or inherited', function (): void {
    ['scene' => $s, 'host' => $host, 'ip' => $ip] = markingsScene();

    $s->analyst->put("/api/incidents/INC-0001/records/{$host}/markings", ['version' => 2, 'pap' => 'RED'])->assertOk()
        ->assertJsonPath('tlp_inherited', false)->assertJsonPath('pap_inherited', false);
    $s->lead->put("/api/incidents/INC-0001/records/{$ip}/markings", ['version' => 1, 'tlp' => 'GREEN'])->assertOk()
        ->assertJsonPath('tlp_inherited', false)->assertJsonPath('pap_inherited', true);
});

it('hides a non-member (404) from the export pages', function (string $path): void {
    markingsScene();

    Web::as(Web::named('outsider'))->get("/incidents/INC-0001/{$path}")->assertNotFound();
})->with(['exports', 'timeline/export']);

it('lists exports with the Lead-only parts held back from others', function (): void {
    ['scene' => $s] = markingsScene();
    $s->lead->post('/api/incidents/INC-0001/stix-exports', ['ceiling' => 'GREEN'])->assertStatus(202);
    $s->lead->post('/api/incidents/INC-0001/bundle-exports')->assertStatus(202);
    $s->lead->post('/api/incidents/INC-0001/timeline/exports', ['format' => 'csv'])->assertStatus(202);

    Web::as(Web::named('lead'))->get('/incidents/INC-0001/exports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Exports/Index')
        ->where('exports.default_ceiling', 'AMBER')
        ->has('exports.stix', 1)
        ->where('exports.stix.0.ceiling', 'GREEN')
        ->has('exports.bundles', 1)
        ->has('exports.timeline', 1)
        ->where('exports.can_bundle', true)
        ->where('exports.can_name_individuals', true));
    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/exports')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->has('exports.stix', 1)
        ->has('exports.bundles', 0)
        ->where('exports.can_bundle', false)
        ->where('exports.can_name_individuals', false));
});

it('carries the Timeline filter from the query string into the export form', function (): void {
    markingsScene();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/timeline/export?host=HO-001&host=HO-002&review_state[]=accepted&text=rdp&bogus=1')
        ->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Exports/Timeline')
        ->where('timeline.default_ceiling', 'AMBER')
        ->where('timeline.filters', ['review_state' => ['accepted'], 'host' => ['HO-001', 'HO-002'], 'text' => 'rdp', 'include_host_ips' => true]));
});

it('refuses Agents the export pages', function (): void {
    markingsScene();
    $agent = Principal::query()->where('username', 'like', 'agent:%')->firstOrFail();

    Web::as($agent)->get('/incidents/INC-0001/exports')->assertNotFound();
});
