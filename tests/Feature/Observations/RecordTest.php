<?php

declare(strict_types=1);

use App\Models\Principal;
use Illuminate\Support\Facades\Http;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

// A CVE outside Reference Data and the Mirror is looked up at NVD (ADR 0035); here NVD is down.
beforeEach(fn () => Http::fake(['*' => Http::response('', 503)]));

it('records every kind with a gap-free code and its canonical natural key', function (): void {
    $s = ObservationScene::make();

    $host = $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'FS-01', 'os' => 'Windows Server 2022', 'host_type' => 'virtual'])
        ->assertCreated()
        ->assertJsonPath('code', 'HO-001')
        ->assertJsonPath('kind', 'host')
        ->assertJsonPath('name', 'FS-01')
        ->assertJsonPath('attributes.os', 'Windows Server 2022')
        ->assertJsonPath('review_state', 'accepted')
        ->assertJsonPath('created_by', 'analyst')
        ->assertJsonPath('author_kind', 'human')
        ->assertJsonPath('version', 1)
        ->assertJsonPath('relationships', 0)
        ->assertJsonPath('merged_into', null);
    expect($host->json('attributes.host_type'))->toBe('virtual');

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'FS-02'])->assertCreated()->assertJsonPath('code', 'HO-002');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'ip_address', 'address' => '2001:0DB8:0:0:0:0:0:1'])
        ->assertCreated()->assertJsonPath('code', 'IP-001')->assertJsonPath('name', '2001:db8::1');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'domain_name', 'name' => 'Evil.Example.COM.'])
        ->assertCreated()->assertJsonPath('code', 'DN-001')->assertJsonPath('name', 'evil.example.com');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'network', 'cidr' => '10.1.2.3/8'])
        ->assertCreated()->assertJsonPath('code', 'NW-001')->assertJsonPath('name', '10.0.0.0/8');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'user_account', 'account_type' => 'windows-domain', 'login' => 'CORP\svc_backup'])
        ->assertCreated()->assertJsonPath('code', 'UA-001')->assertJsonPath('name', 'CORP\svc_backup');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'file', 'path' => 'C:\Windows\Temp\payload.exe', 'sha256' => strtoupper(hash('sha256', 'x'))])
        ->assertCreated()->assertJsonPath('code', 'FI-001')->assertJsonPath('name', 'payload.exe')->assertJsonPath('attributes.sha256', hash('sha256', 'x'));
});

it('records a Service on a Host and an Exposure on either', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'service', 'port' => 445, 'protocol' => 'tcp', 'product' => 'Samba', 'host' => $host])
        ->assertCreated()->assertJsonPath('code', 'SV-001')->assertJsonPath('name', '445/tcp')->assertJsonPath('attributes.host', $host);
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'exposure', 'target' => 'SV-001', 'weakness' => 'SMB signing not required'])
        ->assertCreated()->assertJsonPath('code', 'EX-001')->assertJsonPath('attributes.status', 'suspected')->assertJsonPath('attributes.target', 'SV-001');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'exposure', 'target' => $host, 'weakness' => 'No EDR', 'status' => 'confirmed', 'confidence' => 80])
        ->assertCreated()->assertJsonPath('attributes.confidence', 80);
});

it('refuses a natural key already recorded, ignoring case and notation', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'FS-01']);
    $s->record('ip_address', ['address' => '2001:db8::1']);
    $s->record('network', ['cidr' => '10.0.0.0/8']);

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'fs-01'])->assertConflict()->assertJsonPath('message', 'Already recorded in this Incident as HO-001.');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'ip_address', 'address' => '2001:DB8:0::1'])->assertConflict();
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'network', 'cidr' => '10.9.9.9/8'])->assertConflict();
});

it('refuses invalid values and fields the kind does not have', function (array $body): void {
    /** @var array<string, mixed> $body */
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post('/api/incidents/INC-0001/observations', $body)->assertUnprocessable();
})->with([
    'unknown kind' => [['kind' => 'wizard', 'name' => 'x']],
    'bad address' => [['kind' => 'ip_address', 'address' => '300.1.1.1']],
    'address with prefix' => [['kind' => 'ip_address', 'address' => '10.0.0.1/24']],
    'bad dns name' => [['kind' => 'domain_name', 'name' => 'bad_.-name..com']],
    'bad cidr' => [['kind' => 'network', 'cidr' => '10.0.0.0/33']],
    'port out of range' => [['kind' => 'service', 'port' => 70000, 'protocol' => 'tcp']],
    'protocol' => [['kind' => 'service', 'port' => 80, 'protocol' => 'icmp']],
    'service host is not a host' => [['kind' => 'service', 'port' => 80, 'protocol' => 'tcp', 'host' => 'HO-009']],
    'file without hash or path' => [['kind' => 'file', 'name' => 'a.bin']],
    'short sha256' => [['kind' => 'file', 'sha256' => 'abc']],
    'host with address' => [['kind' => 'host', 'name' => 'x', 'address' => '10.0.0.1']],
    'host without name' => [['kind' => 'host']],
    'exposure of nothing' => [['kind' => 'exposure', 'target' => 'HO-001']],
    'exposure of both' => [['kind' => 'exposure', 'target' => 'HO-001', 'weakness' => 'x', 'vulnerability' => 'CVE-2020-0796']],
    'exposure of a vulnerability not in Reference Data' => [['kind' => 'exposure', 'target' => 'HO-001', 'vulnerability' => 'CVE-2020-0796']],
    'exposure on a file' => [['kind' => 'exposure', 'target' => 'FI-001', 'weakness' => 'x']],
    'exposure confidence' => [['kind' => 'exposure', 'target' => 'HO-001', 'weakness' => 'x', 'confidence' => 101]],
]);

it('lets an Exposure name a Vulnerability from Reference Data by CVE id', function (): void {
    $s = ObservationScene::make();
    $admin = Api::as(Principal::factory()->admin()->create(['username' => 'root']));
    $admin->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'x', 'external_id' => 'CVE-2020-0796'])->assertCreated();
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'exposure', 'target' => $host, 'vulnerability' => 'cve-2020-0796'])
        ->assertCreated()->assertJsonPath('attributes.vulnerability', 'CVE-2020-0796')->assertJsonPath('name', 'CVE-2020-0796 on HO-001');
});

it('keeps Observations inside their Incident and by role', function (): void {
    $s = ObservationScene::make();
    $body = ['kind' => 'host', 'name' => 'fs-01'];

    $s->viewer->post('/api/incidents/INC-0001/observations', $body)->assertForbidden();
    $s->outsider->post('/api/incidents/INC-0001/observations', $body)->assertNotFound();
    $s->outsider->get('/api/incidents/INC-0001/observations')->assertNotFound();
    $s->lead->post('/api/incidents/INC-0001/observations', $body)->assertCreated();
    $s->viewer->get('/api/incidents/INC-0001/observations')->assertOk()->assertJsonCount(1);

    $s->lead->post('/api/incidents', ['title' => 'Second'])->assertCreated();
    $s->lead->post('/api/incidents/INC-0002/observations', $body)->assertCreated()->assertJsonPath('code', 'HO-001');
});

it('starts an Agent\'s Observations proposed', function (): void {
    $s = ObservationScene::make();

    $s->agent->post('/api/incidents/INC-0001/observations', ['kind' => 'host', 'name' => 'fs-01'])
        ->assertCreated()->assertJsonPath('review_state', 'proposed')->assertJsonPath('author_kind', 'agent')->assertJsonPath('created_by', 'agent:triage-bot');
});

it('lists, filters and searches', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);
    $s->record('ip_address', ['address' => '10.0.0.5']);
    $s->record('domain_name', ['name' => 'evil.example.com']);

    expect(Json::column($s->get('observations'), 'code'))->toBe(['HO-001', 'IP-001', 'DN-001']);
    expect(Json::column($s->get('observations?kind=ip_address'), 'code'))->toBe(['IP-001']);
    expect(Json::column($s->get('observations?q=EVIL'), 'code'))->toBe(['DN-001']);
    expect(Json::column($s->get('observations?q=10.0.0'), 'code'))->toBe(['IP-001']);
    $s->get('observations?kind=bogus')->assertUnprocessable();
});

it('records an Identity and a Threat Actor', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'identity', 'name' => 'Finance team', 'identity_class' => 'group'])
        ->assertCreated()->assertJsonPath('code', 'ID-001')->assertJsonPath('attributes.identity_class', 'group');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'identity', 'name' => 'finance team', 'identity_class' => 'group'])->assertConflict();
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'identity', 'name' => 'finance team'])->assertCreated()->assertJsonPath('attributes.identity_class', 'unspecified');
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'threat_actor', 'name' => 'Grey Heron', 'threat_actor_types' => ['criminal', 'hacker', 'criminal']])
        ->assertCreated()->assertJsonPath('code', 'TA-001')->assertJsonPath('attributes.threat_actor_types', ['criminal', 'hacker']);
    $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'threat_actor', 'name' => 'x', 'threat_actor_types' => ['wizard']])->assertUnprocessable();
});

it('merges list-valued fields: conflicts are resolved by choosing a side', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('threat_actor', ['name' => 'Grey Heron', 'threat_actor_types' => ['criminal']]);
    $b = $s->record('threat_actor', ['name' => 'Heron Group', 'threat_actor_types' => ['hacker', 'spy']]);
    $url = "/api/incidents/INC-0001/observations/{$b}/merge";
    $body = [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'citations' => [['evidence' => 'EV-001']]];

    $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk()
        ->assertJsonPath('fields.1', ['field' => 'threat_actor_types', 'survivor' => 'criminal', 'absorbed' => 'hacker, spy', 'state' => 'conflict']);
    $s->analyst->post($url, $body)->assertUnprocessable();
    $s->analyst->post($url, [...$body, 'resolutions' => ['name' => 'survivor', 'threat_actor_types' => 'absorbed']])->assertCreated()
        ->assertJsonPath('survivor.attributes.threat_actor_types', ['hacker', 'spy']);
});
