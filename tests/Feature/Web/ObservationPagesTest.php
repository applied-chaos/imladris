<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Observations\Kind;
use Inertia\Testing\AssertableInertia;
use Tests\Support\ObservationScene;
use Tests\Support\Web;

/** @return array{host: string, ip: string} */
function observationPages(): array
{
    $scene = ObservationScene::make();
    $host = $scene->record('host', ['name' => 'fs-fin-01']);
    $ip = $scene->record('ip_address', ['address' => '10.20.4.11']);
    $scene->record('service', ['protocol' => 'tcp', 'port' => 445, 'host' => $host]);

    return ['host' => $host, 'ip' => $ip];
}

it('lists live Observations with kind counts, filters by kind and search, and flags inherited markings', function (): void {
    observationPages();

    Web::asNamed('viewer')->get('/incidents/INC-0001/observations')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Observations/Index')
        ->where('list.total', 3)
        ->where('list.kind_counts.host', 1)
        ->where('list.can_write', false)
        ->where('list.rows.0.observation.code', 'HO-001')
        ->where('list.rows.0.tlp_inherited', true)
        ->where('list.rows.0.verdict', null));

    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?kind='.Kind::IpAddress->value)->assertInertia(fn (AssertableInertia $page) => $page
        ->where('list.total', 1)->where('list.rows.0.observation.code', 'IP-001'));
    Web::asNamed('viewer')->get('/incidents/INC-0001/observations?q=fs-fin')->assertInertia(fn (AssertableInertia $page) => $page
        ->where('list.total', 1));
});

it('shows an Observation with its Relationships and the Services on a Host', function (): void {
    ['host' => $host, 'ip' => $ip] = observationPages();
    ObservationScene::relate($ip, $host, 'resolves-to');

    Web::asNamed('analyst')->get("/incidents/INC-0001/observations/{$host}")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Observations/Show')
        ->where('page.observation.code', $host)
        ->has('page.observation.incoming', 1)
        ->has('page.children', 1)
        ->where('page.can_write', true)
        ->where('page.can_merge', true));
    Web::asNamed('viewer')->get("/incidents/INC-0001/observations/{$host}")->assertInertia(fn (AssertableInertia $page) => $page
        ->where('page.can_write', false)->where('page.can_merge', false));
});

it('refuses the Observation pages to non-members, Admins and under-role members', function (): void {
    ['host' => $host] = observationPages();
    Principal::factory()->admin()->create(['username' => 'root']);

    foreach (['outsider', 'root'] as $who) {
        foreach (['/observations', "/observations/{$host}", '/graph', '/observations/new', "/observations/{$host}/merge"] as $path) {
            Web::asNamed($who)->get("/incidents/INC-0001{$path}")->assertNotFound();
        }
    }
    foreach (['/observations/new', "/observations/{$host}/merge"] as $path) {
        Web::asNamed('viewer')->get("/incidents/INC-0001{$path}")->assertForbidden();
    }
    Web::asNamed('viewer')->get('/incidents/INC-0001/graph')->assertOk();
});

it('offers registered Evidence and live Observations on the form', function (): void {
    observationPages();
    ObservationScene::evidence('EV-001');

    Web::asNamed('analyst')->get('/incidents/INC-0001/observations/new')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Observations/Create')
        ->has('form.observations', 3)
        ->has('form.evidence', 1)
        ->where('form.evidence.0.code', 'EV-001'));
});

it('names the survivor and offers only same-Kind candidates on the Merge page', function (): void {
    $scene = ObservationScene::make();
    $one = $scene->record('ip_address', ['address' => '10.0.0.1']);
    $scene->record('ip_address', ['address' => '10.0.0.2']);
    $scene->record('host', ['name' => 'h']);

    Web::asNamed('lead')->get("/incidents/INC-0001/observations/{$one}/merge?absorb=IP-002")->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Observations/Merge')
        ->where('subject.code', $one)
        ->has('candidates', 1)
        ->where('absorb', 'IP-002'));
});

it('serves Reference Data to any signed-in person with their edit rights', function (): void {
    ObservationScene::make();

    Web::asNamed('analyst')->get('/reference-data')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
        ->component('ReferenceData/Index')->where('can_propose', true)->where('can_edit', false)->where('incident', null));
    Web::asNamed('outsider')->get('/reference-data')->assertOk();
});

it('lists installed Software on a Host, and Hosts and Services on Software', function (): void {
    $scene = ObservationScene::make();
    $host = $scene->record('host', ['name' => 'fs-fin-01']);
    $sw = $scene->record('software', ['name' => 'OpenSSH', 'product_version' => '9.2']);
    $scene->record('service', ['protocol' => 'tcp', 'port' => 22, 'host' => $host, 'software' => $sw]);
    ObservationScene::relate($sw, $host, 'installed-on');

    Web::asNamed('viewer')->get("/incidents/INC-0001/observations/{$host}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.installs', 1)->where('page.installs.0.observation.code', $sw));
    Web::asNamed('viewer')->get("/incidents/INC-0001/observations/{$sw}")->assertInertia(fn (AssertableInertia $page) => $page
        ->has('page.installs', 1)->where('page.installs.0.observation.code', $host)->has('page.children', 1));
});

it('redirects a Relationship code to the Observation it hangs off', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'ws01']);
    $s->record('ip_address', ['address' => '203.0.113.9']);
    ObservationScene::relate('HO-001', 'IP-001', 'communicates-with');
    $web = Web::as(Web::named('viewer'));

    $web->get('/incidents/INC-0001/observations/RL-001')->assertRedirect('/incidents/INC-0001/observations/HO-001#RL-001');
    $web->get('/incidents/INC-0001/observations/RL-099')->assertNotFound();
    $web->get('/incidents/INC-0001/observations/VD-001')->assertNotFound();
});

it('maps every Observation prefix in the front end link table', function (): void {
    $table = file_get_contents(base_path('resources/js/lib/codes.ts'));

    foreach (Kind::cases() as $kind) {
        expect($table)->toContain("'{$kind->prefix()}'");
    }
});
