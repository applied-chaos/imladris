<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/**
 * @param  array<string, mixed>  $bundle
 * @return TestResponse<Response>
 */
function pushBundle(ObservationScene $s, array $bundle, bool $agent = false): TestResponse
{
    return ($agent ? $s->agent : $s->analyst)->postRaw(Bundles::IMPORTS, json_encode($bundle, JSON_THROW_ON_ERROR));
}

it('serves the published Import Bundle schema', function (): void {
    $s = ObservationScene::make();

    $s->viewer->get('/api/import-bundle/schema')->assertOk()
        ->assertJsonPath('properties.bundle_version.enum', ['1.0', '1.2', '1.3', '2.0', '2.1', '2.2'])
        ->assertJsonPath('$defs.ObservationRecord.properties.tlp.default', null);
});

it('loads a small bundle inline as one Import', function (): void {
    $s = ObservationScene::make();

    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9')]))
        ->assertCreated()
        ->assertJsonPath('already_imported', false)
        ->assertJsonPath('batch.code', 'IM-001')
        ->assertJsonPath('batch.status', 'succeeded')
        ->assertJsonPath('batch.source', 'EDR export')
        ->assertJsonPath('batch.created', 2)
        ->assertJsonPath('batch.author', 'analyst');

    $s->get('observations')->assertOk()->assertJsonCount(2);
});

it('answers the same bytes with the earlier Import and changes nothing', function (): void {
    $s = ObservationScene::make();
    $bundle = Bundles::make([Bundles::host('h1', 'fs-01')]);
    pushBundle($s, $bundle)->assertCreated();

    pushBundle($s, $bundle)->assertOk()->assertJsonPath('already_imported', true)->assertJsonPath('batch.code', 'IM-001');

    expect(DB::table('imports')->count())->toBe(1)->and(DB::table('observations')->count())->toBe(1);
});

it('matches records that already exist by natural key', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);

    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::host('h2', 'fs-02')]))->assertCreated()
        ->assertJsonPath('batch.code', 'IM-001')->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 1);
    pushBundle($s, Bundles::make([Bundles::host('x', 'fs-02'), Bundles::host('y', 'fs-03')], 'second source'))->assertCreated()
        ->assertJsonPath('batch.code', 'IM-002')->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 1);

    expect(DB::table('observations')->count())->toBe(3);
});

it('refuses a bundle that fails the schema, naming the record, and stores nothing', function (): void {
    $s = ObservationScene::make();
    $bundle = Bundles::make([Bundles::host('h1', 'fs-01'), ['type' => 'verdict', 'id' => 'v1', 'observation' => 'h1', 'verdict' => 'evil', 'citations' => []]]);

    $response = pushBundle($s, $bundle)->assertUnprocessable()->assertJsonValidationErrors('bundle');
    expect(Bundles::problems($response))->toContain('record v1');

    expect(DB::table('imports')->count())->toBe(0)->and(DB::table('observations')->count())->toBe(0);
});

it('applies all or nothing and reports every problem', function (): void {
    $s = ObservationScene::make();
    $bundle = Bundles::make([
        Bundles::host('h1', 'fs-01'),
        Bundles::host('h2', ''),
        ['type' => 'relationship', 'id' => 'r1', 'relationship_type' => 'related-to', 'source' => 'h1', 'target' => 'HO-099'],
    ]);

    $errors = pushBundle($s, $bundle)->assertUnprocessable()->json('errors.bundle');

    expect($errors)->toBeArray()->and(is_countable($errors) ? count($errors) : 0)->toBeGreaterThanOrEqual(2)
        ->and(DB::table('observations')->count())->toBe(0)->and(DB::table('imports')->count())->toBe(0);
});

it('refuses duplicate bundle ids and ids shaped like codes', function (): void {
    $s = ObservationScene::make();

    pushBundle($s, Bundles::make([Bundles::host('h1', 'a'), Bundles::host('h1', 'b')]))->assertUnprocessable();
    pushBundle($s, Bundles::make([Bundles::host('HO-001', 'a')]))->assertUnprocessable();
    pushBundle($s, Bundles::make([]))->assertUnprocessable();
    pushBundle($s, Bundles::make([Bundles::host('h1', 'a')], version: '9.9'))->assertUnprocessable();
});

it('links records by bundle id and cites Evidence', function (): void {
    $s = ObservationScene::make();
    $evidence = ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();
    $cite = [['evidence' => 'EV-001', 'sha256' => $evidence->sha256, 'locator' => 'line 3']];

    pushBundle($s, Bundles::make([
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'Initial access by phishing', 'confidence' => 70, 'citations' => [['target' => 'EV-001'], ['target' => 'r1'], ['target' => 'v1'], ['target' => 'l1']]],
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'uses', 'source' => 'ta', 'reference' => 'T1566', 'citations' => $cite],
        ['type' => 'verdict', 'id' => 'v1', 'observation' => 'ip', 'verdict' => 'malicious', 'citations' => $cite],
        ['type' => 'relationship', 'id' => 'r1', 'relationship_type' => 'resolves-to', 'source' => 'dom', 'target' => 'ip', 'citations' => $cite],
        ['type' => 'observation', 'id' => 'svc', 'data' => ['kind' => 'service', 'host' => 'h1', 'port' => 22, 'protocol' => 'tcp']],
        ['type' => 'observation', 'id' => 'ta', 'data' => ['kind' => 'threat_actor', 'name' => 'HERON-7'], 'citations' => $cite],
        Bundles::ip('ip', '203.0.113.9'),
        ['type' => 'observation', 'id' => 'dom', 'data' => ['kind' => 'domain_name', 'name' => 'evil.example']],
        Bundles::host('h1', 'fs-01'),
    ]))->assertCreated()->assertJsonPath('batch.created', 9)->assertJsonPath('batch.status', 'succeeded');

    expect(DB::table('relationships')->count())->toBe(1)->and(DB::table('verdicts')->count())->toBe(1)->and(DB::table('reference_links')->count())->toBe(1)
        ->and(DB::table('findings')->count())->toBe(1)->and(DB::table('citations')->count())->toBeGreaterThanOrEqual(4)
        ->and(DB::table('observations')->where('kind', 'service')->whereNotNull('host_id')->count())->toBe(1);
    $s->get('findings/FD-001')->assertOk()->assertJsonPath('support.supported', true);
});

it('reads NDJSON with the header on the first line and reports the line at fault', function (): void {
    $s = ObservationScene::make();
    $lines = [
        json_encode(['bundle_version' => '2.0', 'source' => 'nmap scan']),
        json_encode(Bundles::host('h1', 'fs-01')),
        json_encode(Bundles::ip('ip1', '203.0.113.9')),
    ];
    $s->analyst->postRaw(Bundles::IMPORTS, implode("\n", $lines)."\n", 'application/x-ndjson')->assertCreated()->assertJsonPath('batch.created', 2)->assertJsonPath('batch.source', 'nmap scan');

    $bad = [json_encode(['bundle_version' => '2.0', 'source' => 'x']), json_encode(Bundles::host('h9', 'ok')), json_encode(['type' => 'observation', 'id' => 'h8'])];
    $s->analyst->postRaw(Bundles::IMPORTS, implode("\n", $bad), 'application/x-ndjson')->assertUnprocessable();
    expect(Bundles::problems($s->analyst->postRaw(Bundles::IMPORTS, implode("\n", $bad), 'application/x-ndjson')))->toContain('line 3');
});

it('lands an Agent Import proposed and honours a human Import carrying review states', function (): void {
    $s = ObservationScene::make();

    pushBundle($s, Bundles::make([Bundles::host('h1', 'agent-host', ['review_state' => 'accepted'])]), agent: true)->assertCreated()
        ->assertJsonPath('batch.author_kind', 'agent')->assertJsonPath('batch.review_state', 'proposed');
    pushBundle($s, Bundles::make([Bundles::host('a', 'one', ['review_state' => 'proposed']), Bundles::host('b', 'two', ['review_state' => 'rejected']), Bundles::host('c', 'three')], 'export'))->assertCreated();

    $states = DB::table('observations')->orderBy('name')->pluck('review_state', 'name')->all();
    expect($states)->toBe(['agent-host' => 'proposed', 'one' => 'proposed', 'three' => 'accepted', 'two' => 'rejected']);
});

it('lets Viewers and members read Imports, hides them from outsiders, and refuses Viewers writing', function (): void {
    $s = ObservationScene::make();
    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9')]))->assertCreated();
    pushBundle($s, Bundles::make([Bundles::host('h2', 'fs-02')], 'second'))->assertCreated();

    expect(Json::column($s->viewer->get(Bundles::IMPORTS)->assertOk(), 'code'))->toBe(['IM-002', 'IM-001']);
    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertOk()->assertJsonPath('records', 2)->assertJsonPath('counts.0.type', 'observation')->assertJsonPath('counts.0.records', 2);
    $s->viewer->postRaw(Bundles::IMPORTS, '{}')->assertForbidden();
    $s->outsider->get(Bundles::IMPORTS)->assertNotFound();
    $s->viewer->get(Bundles::IMPORTS.'/IM-009')->assertNotFound();
});

it('finds Imports in Incident search by code or source', function (): void {
    $s = ObservationScene::make();
    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01')], 'Defender export'))->assertCreated();

    $hits = Json::rows($s->viewer->get('/api/incidents/INC-0001/search?q=defender'), 'hits');
    expect($hits)->toHaveCount(1)->and($hits[0])->toMatchArray(['kind' => 'import', 'code' => 'IM-001', 'title' => 'Defender export']);
    Json::rows($s->viewer->get('/api/incidents/INC-0001/search?q=IM-001'), 'hits');
    $s->outsider->get('/api/incidents/INC-0001/search?q=defender')->assertNotFound();
});

it('records the parser a bundle names and shows it on the Import', function (): void {
    $s = ObservationScene::make();
    $parser = ['name' => 'csv', 'version' => '1.4.0', 'options' => ['tz' => 'Europe/Oslo', 'year' => 2026], 'mapping_sha256' => str_repeat('a', 64)];

    pushBundle($s, [...Bundles::make([Bundles::host('h1', 'fs-01')]), 'parser' => $parser])->assertCreated()
        ->assertJsonPath('batch.source', 'EDR export')->assertJsonPath('batch.parser', $parser);

    $s->get('imports/IM-001')->assertOk()->assertJsonPath('parser', $parser);
    expect(DB::table('imports')->value('parser'))->toBeString();
});

it('shows no parser for a bundle without one and keeps a minimal parser minimal', function (): void {
    $s = ObservationScene::make();
    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01')]))->assertCreated()->assertJsonPath('batch.parser', null);

    pushBundle($s, [...Bundles::make([Bundles::host('h2', 'fs-02')]), 'parser' => ['name' => 'nmap', 'version' => '1']])->assertCreated()
        ->assertJsonPath('batch.parser', ['name' => 'nmap', 'version' => '1', 'options' => null, 'mapping_sha256' => null]);
});

it('refuses a malformed parser header', function (): void {
    $s = ObservationScene::make();
    $bad = [['name' => 'csv'], ['name' => '', 'version' => '1'], ['name' => 'csv', 'version' => '1', 'mapping_sha256' => 'abc'], ['name' => 'csv', 'version' => '1', 'extra' => true]];

    foreach ($bad as $parser) {
        $response = pushBundle($s, [...Bundles::make([Bundles::host('h1', 'fs-01')]), 'parser' => $parser])->assertUnprocessable();
        expect(Bundles::problems($response))->toContain('parser');
    }
    expect(DB::table('imports')->count())->toBe(0);
});

it('imports a targets Reference Link and matches it on a rerun', function (): void {
    $s = ObservationScene::make();
    $evidence = ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'SMBGhost', 'external_id' => 'CVE-2020-0796'])->assertCreated();
    $bundle = Bundles::make([
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'targets', 'source' => 'ta', 'reference' => 'CVE-2020-0796', 'citations' => [['evidence' => 'EV-001', 'sha256' => $evidence->sha256]]],
        ['type' => 'observation', 'id' => 'ta', 'data' => ['kind' => 'threat_actor', 'name' => 'HERON-7']],
    ]);

    pushBundle($s, $bundle)->assertCreated();
    expect(DB::table('reference_links')->where('type', 'targets')->count())->toBe(1);
    pushBundle($s, Bundles::make([
        ['type' => 'reference_link', 'id' => 'l1', 'link_type' => 'targets', 'source' => 'ta', 'reference' => 'CVE-2020-0796'],
        ['type' => 'observation', 'id' => 'ta', 'data' => ['kind' => 'threat_actor', 'name' => 'HERON-7']],
    ]));
    expect(DB::table('reference_links')->count())->toBe(1);
});

it('imports a Mutex on a Host named by bundle id, X.509 Certificates, and a rerun matches them', function (): void {
    $s = ObservationScene::make();
    $records = [
        ['type' => 'observation', 'id' => 'mx1', 'data' => ['kind' => 'mutex', 'name' => 'Global\Evil', 'host' => 'h1']],
        Bundles::host('h1', 'ws-07', ['data' => ['kind' => 'host', 'name' => 'ws-07', 'mac_addresses' => ['AA-BB-CC-DD-EE-FF']]]),
        ['type' => 'observation', 'id' => 'xc1', 'data' => ['kind' => 'x509_certificate', 'sha256' => strtoupper(str_repeat('e', 64)), 'subject' => 'CN=evil.example']],
    ];

    pushBundle($s, Bundles::make($records))->assertCreated()->assertJsonPath('batch.created', 3);
    $s->get('observations?kind=mutex')->assertOk()->assertJsonPath('0.attributes.host', 'HO-001');
    $s->get('observations/HO-001')->assertJsonPath('attributes.mac_addresses', ['aa:bb:cc:dd:ee:ff']);

    $again = Bundles::make([...$records, Bundles::ip('ip1', '203.0.113.9')]);
    pushBundle($s, $again)->assertCreated()->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 3);
});

it('imports an Autonomous System and a belongs-to Relationship from an existing IP code, as the enrichment agent sends them', function (): void {
    $s = ObservationScene::make();
    $evidence = ObservationScene::evidence();
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    $bundle = Bundles::make([
        ['type' => 'observation', 'id' => 'enr_as64496', 'data' => ['kind' => 'autonomous_system', 'number' => 64496, 'rir' => 'RIPE NCC']],
        ['type' => 'relationship', 'id' => 'enr_rel1', 'relationship_type' => 'belongs-to', 'source' => $ip, 'target' => 'enr_as64496', 'citations' => [['evidence' => 'EV-001', 'sha256' => $evidence->sha256, 'locator' => 'rdap']]],
    ]);

    pushBundle($s, $bundle)->assertCreated();
    pushBundle($s, $bundle)->assertOk();

    expect(DB::table('observations')->where('kind', 'autonomous_system')->where('code', 'AS-001')->count())->toBe(1)
        ->and(DB::table('relationships')->where('type', 'belongs-to')->count())->toBe(1);
});

it('imports a Registry Key on a Host named by bundle id, and a rerun matches it', function (): void {
    $s = ObservationScene::make();
    $records = [
        ['type' => 'observation', 'id' => 'rk1', 'data' => ['kind' => 'registry_key', 'host' => 'h1', 'key' => 'HKLM\\Software\\Run', 'value_name' => 'Updater', 'data_type' => 'REG_SZ']],
        Bundles::host('h1', 'ws-07'),
    ];

    pushBundle($s, Bundles::make($records))->assertCreated()->assertJsonPath('batch.created', 2);
    $s->get('observations?kind=registry_key')->assertOk()->assertJsonPath('0.attributes.host', 'HO-001')->assertJsonPath('0.attributes.key', 'HKEY_LOCAL_MACHINE\\Software\\Run');

    $again = Bundles::make([...$records, Bundles::ip('ip1', '203.0.113.9')]);
    pushBundle($s, $again)->assertCreated()->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 2);
});

it('imports a URL by bundle record and a rerun with a differently written copy matches it', function (): void {
    $s = ObservationScene::make();
    $url = static fn (string $value): array => ['type' => 'observation', 'id' => 'u1', 'data' => ['kind' => 'url', 'value' => $value]];

    pushBundle($s, Bundles::make([$url('https://Evil.example:443/a#x')]))->assertCreated()->assertJsonPath('batch.created', 1);
    $s->get('observations?kind=url')->assertOk()->assertJsonPath('0.code', 'UR-001')->assertJsonPath('0.attributes.value', 'https://evil.example/a');

    pushBundle($s, Bundles::make([$url('HTTPS://evil.example/a'), Bundles::ip('ip1', '203.0.113.9')]))
        ->assertCreated()->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 1);
});

it('imports a flow between IP Addresses named by bundle id, and a rerun matches it', function (): void {
    $s = ObservationScene::make();
    $records = [
        ['type' => 'observation', 'id' => 'nt1', 'data' => ['kind' => 'network_traffic', 'src' => 'a', 'dst' => 'b', 'dst_port' => 443, 'protocols' => ['ipv4', 'tcp'], 'start' => '2026-11-28T01:00:00Z']],
        Bundles::ip('a', '10.0.0.5'),
        Bundles::ip('b', '203.0.113.9'),
    ];

    pushBundle($s, Bundles::make($records))->assertCreated()->assertJsonPath('batch.created', 3);
    $s->get('observations?kind=network_traffic')->assertOk()->assertJsonPath('0.attributes.src', 'IP-001')->assertJsonPath('0.attributes.dst', 'IP-002');

    pushBundle($s, Bundles::make([...$records, Bundles::ip('c', '198.51.100.1')]))->assertCreated()->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 3);
});

it('imports Email Addresses, Files and a Message that refers to them by bundle id in lists, and a rerun matches all', function (): void {
    $s = ObservationScene::make();
    $records = [
        ['type' => 'observation', 'id' => 'm1', 'data' => ['kind' => 'email_message', 'from' => 'a1', 'to' => ['a2', 'a3'], 'attachments' => ['f1'], 'message_id' => '<m1@evil.example>', 'subject' => 'Invoice']],
        ['type' => 'observation', 'id' => 'a1', 'data' => ['kind' => 'email_address', 'value' => 'a@evil.example']],
        ['type' => 'observation', 'id' => 'a2', 'data' => ['kind' => 'email_address', 'value' => 'x@corp.example']],
        ['type' => 'observation', 'id' => 'a3', 'data' => ['kind' => 'email_address', 'value' => 'y@corp.example']],
        ['type' => 'observation', 'id' => 'f1', 'data' => ['kind' => 'file', 'name' => 'inv.exe', 'sha256' => hash('sha256', 'inv')]],
    ];

    pushBundle($s, Bundles::make($records))->assertCreated()->assertJsonPath('batch.created', 5);
    $s->get('observations?kind=email_message')->assertOk()->assertJsonPath('0.attributes.from', 'EA-001')->assertJsonPath('0.attributes.to', ['EA-002', 'EA-003'])->assertJsonPath('0.attributes.attachments', ['FI-001']);

    pushBundle($s, Bundles::make([...$records, Bundles::host('h1', 'ws-07')]))->assertCreated()->assertJsonPath('batch.created', 1)->assertJsonPath('batch.matched', 5);
});

it('accepts warnings_only as true, 1, false or 0 and refuses anything else', function (): void {
    $s = ObservationScene::make();
    pushBundle($s, Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('ip1', '203.0.113.9')]))->assertCreated();
    $records = Bundles::IMPORTS.'/IM-001/records';

    foreach (['true', '1'] as $on) {
        $s->analyst->get("{$records}?warnings_only={$on}")->assertOk()->assertJsonPath('total', 0);
    }
    foreach (['false', '0'] as $off) {
        $s->analyst->get("{$records}?warnings_only={$off}")->assertOk()->assertJsonPath('total', 2);
    }
    $s->analyst->get("{$records}?warnings_only=maybe")->assertUnprocessable();
});

it('warns when a new Host, Domain or account looks like one already recorded, in the Incident or earlier in the bundle', function (): void {
    $s = ObservationScene::make();
    pushBundle($s, Bundles::make([Bundles::host('h1', 'FS-01.corp.example')]))->assertCreated();
    pushBundle($s, Bundles::make([
        Bundles::host('h2', 'fs-01'),
        Bundles::host('h3', 'web-02'),
        Bundles::host('h4', 'WEB-02.lab'),
        Bundles::host('h5', 'db-03'),
    ]))->assertCreated();

    $items = Json::rows($s->analyst->get(Bundles::IMPORTS.'/IM-002/records')->assertOk(), 'items');
    expect(array_column($items, 'warnings', 'code'))->toBe(['HO-002' => ['duplicates HO-001'], 'HO-003' => [], 'HO-004' => ['duplicates HO-003'], 'HO-005' => []]);
});
