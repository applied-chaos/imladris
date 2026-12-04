<?php

declare(strict_types=1);

use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Jobs\GenerateStixExport;
use App\Models\Principal;
use App\ReferenceData\ReferenceItem;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;
use Tests\Support\StixSchema;
use Tests\Support\TimelineScene;

const STIX = TimelineScene::BASE.'/stix-exports';

/**
 * @param  array<string, mixed>  $options
 * @return array{bundle: array<string, mixed>, raw: string, export: array<string, mixed>}
 */
function exportStix(Api $as, array $options = [], string $incident = 'INC-0001'): array
{
    $created = $as->post("/api/incidents/{$incident}/stix-exports", $options)->assertStatus(202);
    $id = Json::string($created, 'id');
    app()->call([new GenerateStixExport($id), 'handle']);
    $raw = (string) $as->get("/api/incidents/{$incident}/stix-exports/{$id}/download")->assertOk()->getContent();

    $export = $as->get("/api/incidents/{$incident}/stix-exports/{$id}")->assertOk()->json();
    assert(is_array($export));

    /** @var array<string, mixed> $export */
    return ['bundle' => Parsed::decode($raw), 'raw' => $raw, 'export' => $export];
}

/**
 * @param  array<string, mixed>  $bundle
 * @return list<array<string, mixed>>
 */
function stixObjects(array $bundle, ?string $type = null): array
{
    $objects = Parsed::rows($bundle, 'objects');

    return $type === null ? $objects : array_values(array_filter($objects, static fn (array $o): bool => $o['type'] === $type));
}

it('exports an empty Incident as a valid bundle with the organisation and the Incident', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);

    expect(StixSchema::violations($raw))->toBe([])
        ->and($bundle['type'])->toBe('bundle')
        ->and(stixObjects($bundle, 'incident'))->toHaveCount(1)
        ->and(stixObjects($bundle, 'identity'))->toHaveCount(1);
});

const ATTACK_PATTERN_ID = 'attack-pattern--2b742742-28c3-4e8b-ae4f-bc7e5f9d1a31';

/** One of everything the mapping handles, in the states it has to tell apart. */
function stixScene(): ObservationScene
{
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    ObservationScene::evidence('EV-002');
    $sealed = Evidence::query()->where('code', 'EV-002')->firstOrFail();
    NamedMember::query()->create(['incident_id' => $sealed->incident_id, 'evidence_id' => $sealed->id, 'principal_id' => Principal::query()->where('username', 'lead')->firstOrFail()->id, 'author_id' => $sealed->author_id]);
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']];
    $base = TimelineScene::BASE;

    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566', 'attributes' => ['tactics' => ['initial-access']]])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'vulnerability', 'name' => 'SMBGhost', 'external_id' => 'CVE-2020-0796'])->assertCreated();
    ReferenceItem::query()->where('external_id', 'T1566')->update(['stix_id' => ATTACK_PATTERN_ID]);

    $host = $s->record('host', ['name' => 'fs-01', 'os' => 'Windows Server 2022']);
    $s->record('host', ['name' => 'dc-01']);
    $s->record('service', ['port' => 445, 'protocol' => 'tcp', 'host' => $host, 'product' => 'SMB']);
    $actor = $s->record('threat_actor', ['name' => 'HERON-7', 'threat_actor_types' => ['criminal']]);
    $ip = $s->record('ip_address', ['address' => '198.51.100.7']);
    $s->record('ip_address', ['address' => '203.0.113.9'], $s->agent);
    $s->record('domain_name', ['name' => 'evil.example']);
    $s->record('network', ['cidr' => '10.0.0.0/24']);
    $s->record('file', ['name' => 'evil.exe', 'sha256' => str_repeat('a', 64), 'host' => $host]);
    $s->record('file', ['name' => 'x.sh', 'path' => '/var/tmp/x.sh', 'sha256' => str_repeat('b', 64)]);
    $s->record('user_account', ['account_type' => 'windows-local', 'login' => 'backup']);
    $s->record('identity', ['name' => 'Finance team', 'identity_class' => 'group']);
    $s->record('exposure', ['target' => $host, 'vulnerability' => 'CVE-2020-0796', 'status' => 'confirmed', 'confidence' => 70]);
    $s->record('exposure', ['target' => 'SV-001', 'weakness' => 'SMB signing not required']);

    $s->analyst->post("{$base}/relationships", ['type' => 'communicates-with', 'source' => $host, 'target' => $ip, 'description' => 'beacon', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/observations/{$ip}/verdicts", ['verdict' => 'malicious', 'confidence' => 90, 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/observations/{$host}/verdicts", ['verdict' => 'suspicious', 'confidence' => 40, 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/reference-links", ['type' => 'uses', 'source' => $actor, 'reference' => 'T1566', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/reference-links", ['type' => 'attributed-to', 'source' => $actor, 'reference' => 'REF-IS-01', 'citations' => $cite])->assertCreated();
    TimelineScene::event($s, ['description' => 'Logon', 'time' => '2026-11-28T02:00:00Z', 'observations' => [$host, $ip], 'attack_patterns' => ['T1566'], 'citations' => $cite]);
    TimelineScene::event($s, ['description' => 'Beacon', 'time' => '2026-11-28T03:00:00Z'], $s->agent);

    $finding = static fn (string $statement, array $citations) => $s->analyst->post("{$base}/findings", ['statement' => $statement, 'narrative' => 'n', 'confidence' => 80, 'citations' => $citations])->assertCreated();
    $finding('Backup account used', [['target' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']]);
    $finding('Chain', [['target' => 'RL-001'], ['target' => 'EV-001']]);
    $finding('Sealed', [['target' => 'EV-002', 'locator' => 'secret line', 'excerpt' => 'secret']]);
    $finding('Doubtful', [['target' => 'EV-001']]);
    $s->analyst->post("{$base}/review/FD-004/reject", ['reason' => 'wrong'])->assertOk();
    $s->agent->post("{$base}/findings", ['statement' => 'Agent guess', 'narrative' => 'n', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    return $s;
}

/**
 * @param  array<string, mixed>  $bundle
 * @return array<string, mixed>
 */
function stixObject(array $bundle, string $type, string $property, string $value): array
{
    foreach (stixObjects($bundle, $type) as $o) {
        if (($o[$property] ?? null) === $value) {
            return $o;
        }
    }
    throw new RuntimeException("No {$type} with {$property} {$value}");
}

it('exports a full Incident as a bundle that validates against the STIX 2.1 schemas', function (): void {
    $s = stixScene();

    ['raw' => $raw, 'bundle' => $bundle] = exportStix($s->lead);

    expect(StixSchema::violations($raw))->toBe([])
        ->and(count(stixObjects($bundle)))->toBeGreaterThan(30);
});

it('maps observables to standard types with STIX deterministic ids', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);

    expect(stixObject($bundle, 'ipv4-addr', 'value', '198.51.100.7')['id'])->toBe('ipv4-addr--12592121-be4c-5a93-a813-5a5af16e50db')
        ->and(stixObject($bundle, 'file', 'name', 'evil.exe')['id'])->toBe('file--a1087886-15b2-5b3e-a2bf-6a455a7ff013')
        ->and(stixObject($bundle, 'file', 'name', 'evil.exe')['hashes'])->toBe(['SHA-256' => str_repeat('a', 64)])
        ->and(stixObject($bundle, 'ipv4-addr', 'value', '10.0.0.0/24')['type'])->toBe('ipv4-addr')
        ->and(stixObject($bundle, 'domain-name', 'value', 'evil.example')['type'])->toBe('domain-name')
        ->and(stixObject($bundle, 'user-account', 'account_login', 'backup')['account_type'])->toBe('windows-local')
        ->and(stixObject($bundle, 'threat-actor', 'name', 'HERON-7')['threat_actor_types'])->toBe(['criminal'])
        ->and(stixObject($bundle, 'identity', 'name', 'Finance team')['identity_class'])->toBe('group')
        ->and(array_column(stixObjects($bundle, 'ipv4-addr'), 'value'))->not->toContain('203.0.113.9');
});

it('maps a Host to x-imladris-host with its Services embedded, and an Exposure to exposed-to', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $host = stixObject($bundle, 'x-imladris-host', 'name', 'fs-01');
    $exposures = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'exposed-to'));

    expect($host['operating_system'])->toBe('Windows Server 2022')
        ->and(Parsed::rows($host, 'services'))->toHaveCount(1)
        ->and(Parsed::rows($host, 'services')[0]['port'])->toBe(445)
        ->and($exposures)->toHaveCount(2)
        ->and(array_unique(array_column($exposures, 'source_ref')))->toBe([$host['id']])
        ->and(stixObjects($bundle, 'vulnerability'))->toHaveCount(2)
        ->and(array_column(stixObjects($bundle, 'vulnerability'), 'name'))->toContain('CVE-2020-0796', 'SMB signing not required');
    $confirmed = $exposures[0]['confidence'] === 70 ? $exposures[0] : $exposures[1];
    $extension = Parsed::map(Parsed::map($confirmed, 'extensions'), array_keys(Parsed::map($confirmed, 'extensions'))[1]);
    expect($extension)->toHaveKey('status');
});

it('exports only malicious Verdicts as indicators and every Verdict as an extension on its observable', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $indicators = stixObjects($bundle, 'indicator');
    $ip = stixObject($bundle, 'ipv4-addr', 'value', '198.51.100.7');
    $host = stixObject($bundle, 'x-imladris-host', 'name', 'fs-01');
    $verdicts = static fn (array $o): array => Parsed::rows(Parsed::map(Parsed::map($o, 'extensions'), 'extension-definition--'.substr(\App\Stix\Extensions::id('x-imladris-verdict'), 22)), 'verdicts');

    expect($indicators)->toHaveCount(1)
        ->and($indicators[0]['pattern'])->toBe("[ipv4-addr:value = '198.51.100.7']")
        ->and($indicators[0]['pattern_type'])->toBe('stix')
        ->and($indicators[0]['confidence'])->toBe(90)
        ->and($verdicts($ip)[0]['verdict'])->toBe('malicious')
        ->and($verdicts($host)[0]['verdict'])->toBe('suspicious');
});
