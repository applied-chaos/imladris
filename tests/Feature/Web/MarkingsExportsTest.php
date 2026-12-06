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

it('lists every marked record, own and inherited, and counts the ones that inherit', function (): void {
    markingsScene();

    Web::as(Web::named('viewer'))->get('/incidents/INC-0001/markings')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Markings/Index')
        ->where('markings.default_tlp', 'AMBER')
        ->has('markings.rows', 2)
        ->where('markings.rows.0.code', 'HO-001')
        ->where('markings.rows.0.type', 'observation')
        ->where('markings.rows.0.type_label', 'Observation')
        ->where('markings.rows.0.label', 'fs-01')
        ->where('markings.rows.0.tlp', 'RED')
        ->where('markings.rows.0.tlp_inherited', false)
        ->where('markings.rows.0.pap_inherited', true)
        ->where('markings.rows.1.tlp', 'AMBER')
        ->where('markings.rows.1.tlp_inherited', true)
        ->where('markings.inheriting', 1)
        ->where('markings.can_edit', false)
        ->where('markings.can_loosen', false));
});

it('offers editing to an Analyst and loosening only to a Lead who is a person', function (): void {
    markingsScene();

    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('markings.can_edit', true)->where('markings.can_loosen', false));
    Web::as(Web::named('lead'))->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('markings.can_edit', true)->where('markings.can_loosen', true));
});

it('hides a non-member (404) from the markings and export pages', function (string $path): void {
    markingsScene();

    Web::as(Web::named('outsider'))->get("/incidents/INC-0001/{$path}")->assertNotFound();
})->with(['markings', 'exports', 'timeline/export']);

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

it('hides the title of Restricted Evidence from members it does not name', function (): void {
    ['scene' => $s] = markingsScene();
    ObservationScene::evidence('EV-001');
    $s->lead->put('/api/incidents/INC-0001/evidence/EV-001/restriction', ['named_members' => ['lead']])->assertOk();
    $s->lead->put('/api/incidents/INC-0001/records/EV-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    Web::as(Web::named('lead'))->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('markings.rows.0.code', 'EV-001')->where('markings.rows.0.label', 'Log EV-001'));
    Web::as(Web::named('analyst'))->get('/incidents/INC-0001/markings')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('markings.rows.0.code', 'EV-001')->where('markings.rows.0.label', null)->where('markings.rows.0.tlp', 'RED'));
});
