<?php

declare(strict_types=1);

use App\Actions\CourseOfAction;
use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Incidents\Incident;
use App\Indicators\Indicator;
use App\Jobs\GenerateStixExport;
use App\Jobs\GenerateTimelineExport;
use App\Models\Principal;
use App\Observations\Kind;
use App\Observations\Observation;
use App\Records\ReviewState;
use App\ReferenceData\ReferenceItem;
use App\Stix\Extensions;
use App\Stix\Ids;
use App\Stix\Observables;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\ActionScene;
use Tests\Support\Api;
use Tests\Support\IndicatorScene;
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
 * @param  array<array-key, mixed>  $values
 * @return list<string>
 */
function stixStrings(array $values): array
{
    return array_values(array_filter($values, is_string(...)));
}

/**
 * @param  array<string, mixed>  $bundle
 * @return array<string, string> identity class by name
 */
function stixIdentities(array $bundle): array
{
    $out = [];
    foreach (stixObjects($bundle, 'identity') as $identity) {
        $out[Parsed::str($identity, 'name')] = Parsed::str($identity, 'identity_class');
    }

    return $out;
}

/**
 * @param  array<string, mixed>  $bundle
 * @return list<string> the identities that notes name as author
 */
function stixNoteAuthors(array $bundle): array
{
    return array_values(array_unique(array_map(static fn (array $note): string => Parsed::str($note, 'created_by_ref'), stixObjects($bundle, 'note'))));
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
        ->and(array_unique(stixStrings(array_column($exposures, 'source_ref'))))->toBe([$host['id']])
        ->and(stixObjects($bundle, 'vulnerability'))->toHaveCount(2)
        ->and(array_column(stixObjects($bundle, 'vulnerability'), 'name'))->toContain('CVE-2020-0796', 'SMB signing not required');
    $confirmed = ($exposures[0]['confidence'] ?? null) === 70 ? $exposures[0] : $exposures[1];
    $extension = Parsed::map(Parsed::map($confirmed, 'extensions'), array_keys(Parsed::map($confirmed, 'extensions'))[1]);
    expect($extension)->toHaveKey('status');
});

it('exports only malicious Verdicts as indicators and every Verdict as an extension on its observable', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $indicators = stixObjects($bundle, 'indicator');
    $ip = stixObject($bundle, 'ipv4-addr', 'value', '198.51.100.7');
    $host = stixObject($bundle, 'x-imladris-host', 'name', 'fs-01');
    $verdicts = static fn (array $o): array => Parsed::rows(Parsed::map(Parsed::map($o, 'extensions'), 'extension-definition--'.substr(Extensions::id('x-imladris-verdict'), 22)), 'verdicts');

    expect($indicators)->toHaveCount(1)
        ->and($indicators[0]['pattern'])->toBe("[ipv4-addr:value = '198.51.100.7']")
        ->and($indicators[0]['pattern_type'])->toBe('stix')
        ->and($indicators[0]['confidence'])->toBe(90)
        ->and($verdicts($ip)[0]['verdict'])->toBe('malicious')
        ->and($verdicts($host)[0]['verdict'])->toBe('suspicious');
});

it('exports only accepted, Supported Findings, as notes that cite what they rest on', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $notes = stixObjects($bundle, 'note');
    $extension = static fn (array $o): array => Parsed::map(Parsed::map($o, 'extensions'), 'extension-definition--'.substr(Extensions::id('x-imladris-claim'), 22));

    $byAbstract = array_column($notes, null, 'abstract');
    $notes = [$byAbstract['Backup account used'], $byAbstract['Chain']];

    expect(array_keys($byAbstract))->toEqualCanonicalizing(['Backup account used', 'Chain', 'Sealed'])
        ->and($notes[0]['content'])->toBe('n')
        ->and($notes[0]['confidence'])->toBe(80)
        ->and($extension($notes[0])['support'])->toBe('supported')
        ->and(Parsed::rows($extension($notes[0]), 'citations')[0]['excerpt'])->toBe('logon ok')
        ->and(Parsed::rows($extension($notes[1]), 'citations'))->toHaveCount(2)
        ->and($notes[1]['object_refs'])->toContain(stixObjects($bundle, 'incident')[0]['id'])
        ->and($notes[0])->not->toHaveKey('authors');
});

it('withholds Restricted Evidence entirely and counts the Citations to it', function (): void {
    $s = stixScene();

    ['bundle' => $bundle, 'raw' => $raw, 'export' => $export] = exportStix($s->lead);
    $sealed = Evidence::query()->where('code', 'EV-002')->firstOrFail();
    $evidence = stixObjects($bundle, 'x-imladris-evidence');

    expect([str_contains($raw, 'EV-002'), str_contains($raw, $sealed->sha256), str_contains($raw, 'secret line')])->toBe([false, false, false])
        ->and(array_column($evidence, 'name'))->toHaveCount(1)
        ->and($evidence[0]['hashes'])->toHaveKey('SHA-256')
        ->and($evidence[0])->toHaveKeys(['size', 'media_type', 'collected_at', 'custody'])
        ->and($export['citations_withheld'])->toBe(1);
    $incident = Parsed::map(stixObjects($bundle, 'incident')[0], 'extensions');
    expect(array_values($incident)[0])->toHaveKey('citations_withheld');
});

it('leaves out records above the ceiling and counts them, and takes them back when the ceiling is raised', function (): void {
    $s = stixScene();
    $s->lead->put(TimelineScene::BASE.'/records/FD-002/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();
    $s->lead->put(TimelineScene::BASE.'/records/HO-002/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    ['bundle' => $bundle, 'export' => $export] = exportStix($s->lead);
    ['bundle' => $raised, 'export' => $raisedExport] = exportStix($s->lead, ['ceiling' => 'RED']);

    expect(array_column(stixObjects($bundle, 'note'), 'abstract'))->not->toContain('Chain')
        ->and(array_column(stixObjects($bundle, 'x-imladris-host'), 'name'))->toBe(['fs-01'])
        ->and($export['ceiling'])->toBe('AMBER')
        ->and($export['omitted_above_ceiling'])->toBe(2)
        ->and(array_column(stixObjects($raised, 'note'), 'abstract'))->toContain('Chain')
        ->and(array_column(stixObjects($raised, 'x-imladris-host'), 'name'))->toContain('dc-01')
        ->and($raisedExport['omitted_above_ceiling'])->toBe(0);
});

it('marks every object with its TLP 2.0 marking definition', function (): void {
    $s = stixScene();
    $s->lead->put(TimelineScene::BASE.'/records/HO-002/markings', ['version' => 1, 'tlp' => 'GREEN'])->assertOk();

    ['bundle' => $bundle] = exportStix($s->lead, ['ceiling' => 'RED']);

    expect(stixObject($bundle, 'x-imladris-host', 'name', 'dc-01')['object_marking_refs'])->toBe(['marking-definition--bab4a63c-aed9-4cf5-a766-dfca5abac2bb'])
        ->and(stixObject($bundle, 'x-imladris-host', 'name', 'fs-01')['object_marking_refs'])->toBe(['marking-definition--55d920b0-5e8b-4f79-9ee9-91f868d9b421'])
        ->and(array_column(stixObjects($bundle, 'marking-definition'), 'name'))->toContain('TLP:GREEN', 'TLP:AMBER');
});

it('keeps the stored stix_id of Reference Data and links Attack Patterns and Intrusion Sets to their sources', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $actor = stixObject($bundle, 'threat-actor', 'name', 'HERON-7');
    $set = stixObject($bundle, 'intrusion-set', 'name', 'Grey Heron');
    $relationships = stixObjects($bundle, 'relationship');
    $uses = array_values(array_filter($relationships, static fn (array $r): bool => $r['relationship_type'] === 'uses' && $r['source_ref'] === $actor['id']));
    $attributed = array_values(array_filter($relationships, static fn (array $r): bool => $r['relationship_type'] === 'attributed-to'));

    expect(stixObject($bundle, 'attack-pattern', 'name', 'Phishing')['id'])->toBe(ATTACK_PATTERN_ID)
        ->and(Parsed::rows(stixObject($bundle, 'attack-pattern', 'name', 'Phishing'), 'external_references')[0])->toBe(['source_name' => 'mitre-attack', 'external_id' => 'T1566'])
        ->and(stixObject($bundle, 'attack-pattern', 'name', 'Phishing')['kill_chain_phases'])->toBe([['kill_chain_name' => 'mitre-attack', 'phase_name' => 'initial-access']])
        ->and($set['id'])->toStartWith('intrusion-set--')
        ->and(array_column($uses, 'target_ref'))->toContain(ATTACK_PATTERN_ID)
        ->and($uses[0]['source_ref'])->toBe($actor['id'])
        ->and($attributed)->toHaveCount(1)
        ->and([$attributed[0]['source_ref'], $attributed[0]['target_ref']])->toBe([$set['id'], $actor['id']]);
});

it('maps Observation Relationships between exported observables', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $rel = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'communicates-with'));

    expect($rel)->toHaveCount(1)
        ->and($rel[0]['source_ref'])->toBe(stixObject($bundle, 'x-imladris-host', 'name', 'fs-01')['id'])
        ->and($rel[0]['target_ref'])->toBe(stixObject($bundle, 'ipv4-addr', 'value', '198.51.100.7')['id'])
        ->and($rel[0]['description'])->toBe('beacon');
});

it('maps accepted Events to x-imladris-event and leaves out proposed ones', function (): void {
    $s = stixScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $events = stixObjects($bundle, 'x-imladris-event');

    expect($events)->toHaveCount(1)
        ->and($events[0]['description'])->toBe('Logon')
        ->and($events[0]['time'])->toBe('2026-11-28T02:00:00Z')
        ->and($events[0]['observable_refs'])->toHaveCount(2);
});

it('also emits observed-data for each Event with exported observables, linked from the Event', function (): void {
    $s = stixScene();

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    ['bundle' => $again, 'raw' => $rawAgain] = exportStix($s->lead);
    $event = stixObjects($bundle, 'x-imladris-event')[0];
    $observed = stixObjects($bundle, 'observed-data');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($rawAgain)->toBe($raw)
        ->and($observed)->toHaveCount(1)
        ->and($observed[0]['id'])->toBe($event['observed_data_ref'])
        ->and($observed[0]['first_observed'])->toBe('2026-11-28T02:00:00.000Z')
        ->and($observed[0]['last_observed'])->toBe('2026-11-28T02:00:00.000Z')
        ->and($observed[0]['number_observed'])->toBe(1)
        ->and($observed[0]['object_refs'])->toBe($event['observable_refs'])
        ->and($observed[0]['object_marking_refs'])->toBe($event['object_marking_refs'])
        ->and($again)->toBe($bundle);
});

it('gives an Event without exported observables no observed-data', function (): void {
    $s = stixScene();

    TimelineScene::event($s, ['description' => 'Quiet', 'time' => '2026-11-28T04:00:00Z']);
    ['bundle' => $after] = exportStix($s->lead);
    $quiet = array_values(array_filter(stixObjects($after, 'x-imladris-event'), static fn (array $e): bool => $e['description'] === 'Quiet'));

    expect($quiet)->toHaveCount(1)
        ->and($quiet[0])->not->toHaveKey('observed_data_ref')
        ->and(stixObjects($after, 'observed-data'))->toHaveCount(1);
});

it('ends observed-data at the end of the precision window when the Event has no end', function (): void {
    $s = stixScene();
    TimelineScene::event($s, ['description' => 'Day', 'time' => '2026-11-29T00:00:00Z', 'precision' => 'day', 'observations' => [$s->record('host', ['name' => 'fs-02'])]]);

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $day = array_values(array_filter(stixObjects($bundle, 'observed-data'), static fn (array $o): bool => $o['first_observed'] === '2026-11-29T00:00:00.000Z'));

    expect(StixSchema::violations($raw))->toBe([])
        ->and($day)->toHaveCount(1)
        ->and($day[0]['last_observed'])->toBe('2026-11-29T23:59:59.999Z');
});

it('names the organisation as author, Agents as system identities, and individuals only when a Lead asks', function (): void {
    $s = stixScene();
    $s->record('identity', ['name' => 'Agent note target'], $s->agent);
    $s->lead->post(TimelineScene::BASE.'/review/ID-002/accept', ['reason' => 'ok'])->assertOk();

    ['bundle' => $plain] = exportStix($s->lead);
    ['bundle' => $named] = exportStix($s->lead, ['name_individuals' => true]);
    $analyst = Principal::query()->where('username', 'analyst')->firstOrFail()->display_name;
    expect(stixIdentities($plain))->toHaveKey('Imladris', 'organization')
        ->and(count(stixNoteAuthors($plain)))->toBe(1)
        ->and(stixObject($plain, 'identity', 'name', 'Imladris')['id'])->toBe('identity--a638276f-8c4d-59b9-bade-a7a1c362fc25')
        ->and(stixNoteAuthors($plain)[0])->toBe('identity--a638276f-8c4d-59b9-bade-a7a1c362fc25')
        ->and(stixIdentities($plain))->not->toHaveKey($analyst)
        ->and(stixIdentities($named)[$analyst])->toBe('individual')
        ->and(stixObjects($named, 'note')[0]['authors'])->toBe([$analyst])
        ->and(stixIdentities($named))->toHaveKey('agent:triage-bot', 'system');
    $s->analyst->post(STIX, ['name_individuals' => true])->assertForbidden();
});

it('includes the approved Incident Report as a report object referencing everything exported', function (): void {
    $s = stixScene();
    $s->analyst->post(TimelineScene::BASE.'/reports')->assertCreated();
    ['bundle' => $draft] = exportStix($s->lead);
    $s->lead->post(TimelineScene::BASE.'/reports/RP-001/approve', ['version' => 1])->assertOk();

    ['bundle' => $bundle] = exportStix($s->lead);
    $reports = stixObjects($bundle, 'report');
    $refs = stixStrings(Parsed::map($reports[0], 'object_refs'));
    $ids = stixStrings(array_column(stixObjects($bundle), 'id'));

    expect(stixObjects($draft, 'report'))->toBe([])
        ->and($reports)->toHaveCount(1)
        ->and($reports[0]['name'])->toBe('RP-001: Finance intrusion')
        ->and($reports[0]['report_types'])->toBe(['threat-report'])
        ->and($refs)->toContain(stixObjects($bundle, 'incident')[0]['id'], stixObjects($bundle, 'note')[0]['id'])
        ->and(array_diff($refs, $ids))->toBe([])
        ->and(array_filter($refs, static fn (string $r): bool => str_starts_with($r, 'marking-definition--') || str_starts_with($r, 'extension-definition--')))->toBe([])
        ->and(StixSchema::violations(json_encode($bundle, JSON_THROW_ON_ERROR)))->toBe([]);
});

it('exports the same bytes when nothing has changed', function (): void {
    $s = stixScene();

    $first = exportStix($s->lead);
    $second = exportStix($s->lead);
    $third = exportStix($s->lead, ['ceiling' => 'RED']);

    expect($second['raw'])->toBe($first['raw'])
        ->and($second['export']['sha256'])->toBe($first['export']['sha256'])
        ->and($third['raw'])->not->toBe($first['raw']);
});

it('gives each object times from record history, not from the export', function (): void {
    $s = stixScene();
    $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail();

    $object = stixObjects(exportStix($s->lead)['bundle'], 'incident')[0];

    expect($object['created'])->toBe($incident->created_at->utc()->format('Y-m-d\TH:i:s.v\Z'))
        ->and($object['modified'])->toBe($incident->updated_at->utc()->format('Y-m-d\TH:i:s.v\Z'));
});

it('records each export in the audit history with the file hash, for Viewers and above only', function (): void {
    $s = stixScene();

    ['export' => $export, 'raw' => $raw] = exportStix($s->viewer);
    $audit = Parsed::lastAudit('stix_exports', Parsed::str($export, 'id'));

    expect($export['status'])->toBe('succeeded')
        ->and($export['sha256'])->toBe(hash('sha256', $raw))
        ->and($export['exported_by'])->toBe('viewer')
        ->and($audit['sha256'])->toBe(hash('sha256', $raw));
    $s->outsider->post(STIX)->assertNotFound();
    $s->agent->post(STIX)->assertForbidden();
    $s->viewer->post(STIX, ['ceiling' => 'PURPLE'])->assertUnprocessable();
    expect(Json::column($s->viewer->get(STIX)->assertOk(), 'id'))->toHaveCount(1);
});

it('exports a closed Incident', function (): void {
    $s = stixScene();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'contained', 'version' => 1])->assertOk();

    ['export' => $export] = exportStix($s->lead);

    expect($export['status'])->toBe('succeeded');
});

/**
 * @param  array<string, mixed>  $body
 * @return array{bundle: array<string, mixed>, raw: string, response: TestResponse<Response>}
 */
function exportTimelineStix(ObservationScene $s, array $body = []): array
{
    $id = Json::string($s->lead->post(TimelineScene::BASE.'/timeline/exports', ['format' => 'stix', 'include_proposed' => false, ...$body])->assertStatus(202), 'id');
    app()->call([new GenerateTimelineExport($id), 'handle']);
    $response = $s->lead->get(TimelineScene::BASE."/timeline/exports/{$id}/download")->assertOk();
    $raw = (string) $response->getContent();

    return ['bundle' => Parsed::decode($raw), 'raw' => $raw, 'response' => $response];
}

it('exports the Timeline as a valid STIX bundle through the same mapping as the Incident export', function (): void {
    $s = stixScene();

    ['bundle' => $timeline, 'raw' => $raw, 'response' => $response] = exportTimelineStix($s);
    ['bundle' => $incident] = exportStix($s->lead);

    expect(StixSchema::violations($raw))->toBe([])
        ->and($response->headers->get('Content-Type'))->toBe('application/stix+json;version=2.1')
        ->and($response->headers->get('Content-Disposition'))->toContain('INC-0001-timeline.json')
        ->and(stixObjects($timeline, 'x-imladris-event'))->toBe(stixObjects($incident, 'x-imladris-event'))
        ->and(array_column(stixObjects($timeline, 'x-imladris-host'), 'name'))->toBe(['fs-01'])
        ->and(array_column(stixObjects($timeline, 'ipv4-addr'), 'value'))->toBe(['198.51.100.7'])
        ->and(stixObjects($timeline, 'note'))->toBe([])
        ->and(stixObjects($timeline, 'relationship'))->not->toBe([]);
});

it('keeps the Timeline STIX export to the ceiling', function (): void {
    $s = stixScene();
    $s->lead->put(TimelineScene::BASE.'/records/HO-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    ['bundle' => $bundle] = exportTimelineStix($s);
    ['bundle' => $raised] = exportTimelineStix($s, ['ceiling' => 'RED']);

    expect(array_column(stixObjects($bundle, 'x-imladris-host'), 'name'))->toBe([])
        ->and(array_column(stixObjects($raised, 'x-imladris-host'), 'name'))->toBe(['fs-01']);
});

it('exports a targets link as a relationship from the Threat Actor to the vulnerability', function (): void {
    $s = stixScene();
    $actor = $s->record('threat_actor', ['name' => 'HERON-9']);
    $s->analyst->post(TimelineScene::BASE.'/reference-links', ['type' => 'targets', 'source' => $actor, 'reference' => 'CVE-2020-0796', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    ['bundle' => $bundle] = exportStix($s->lead);
    $vulnerability = stixObject($bundle, 'vulnerability', 'name', 'CVE-2020-0796');
    $targets = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'targets' && $r['target_ref'] === $vulnerability['id']));

    expect($targets)->toHaveCount(1)->and($targets[0]['source_ref'])->toStartWith('threat-actor--');
});

function stixSoftwareScene(): ObservationScene
{
    $s = stixScene();
    $base = TimelineScene::BASE;
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'ssh -V']];
    $ssh = $s->record('software', ['name' => 'OpenSSH', 'vendor' => 'OpenBSD', 'product_version' => '9.2', 'cpe' => 'cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*', 'languages' => ['en', 'C']]);
    $s->record('software', ['name' => 'Agent tool', 'vendor' => 'Acme', 'product_version' => '1'], $s->agent);
    $s->record('exposure', ['target' => $ssh, 'vulnerability' => 'CVE-2020-0796', 'status' => 'suspected']);
    $s->analyst->post("{$base}/relationships", ['type' => 'installed-on', 'source' => $ssh, 'target' => 'HO-001', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/relationships", ['type' => 'installed-on', 'source' => $ssh, 'target' => 'HO-002', 'citations' => $cite])->assertCreated();
    $s->agent->post("{$base}/relationships", ['type' => 'installed-on', 'source' => $ssh, 'target' => 'HO-002', 'citations' => $cite]);

    return $s;
}

it('maps Software to a software SCO with the STIX deterministic id and no author', function (): void {
    $s = stixSoftwareScene();

    ['raw' => $raw, 'bundle' => $bundle] = exportStix($s->lead);
    $software = stixObject($bundle, 'software', 'name', 'OpenSSH');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($software['id'])->toBe(Ids::standard('software', ['name' => 'OpenSSH', 'cpe' => 'cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*', 'vendor' => 'OpenBSD', 'version' => '9.2']))
        ->and($software['version'])->toBe('9.2')
        ->and($software['languages'])->toBe(['en'])
        ->and($software)->not->toHaveKey('created_by_ref')
        ->and(array_column(stixObjects($bundle, 'software'), 'name'))->not->toContain('Agent tool');
});

it('exports installed-on as a relationship from the software to the host', function (): void {
    $s = stixSoftwareScene();

    ['bundle' => $bundle] = exportStix($s->lead);
    $software = stixObject($bundle, 'software', 'name', 'OpenSSH');
    $installs = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'installed-on'));
    $hosts = [stixObject($bundle, 'x-imladris-host', 'name', 'fs-01')['id'], stixObject($bundle, 'x-imladris-host', 'name', 'dc-01')['id']];

    expect($installs)->toHaveCount(2)
        ->and(array_unique(stixStrings(array_column($installs, 'source_ref'))))->toBe([$software['id']])
        ->and(stixStrings(array_column($installs, 'target_ref')))->toEqualCanonicalizing($hosts);
});

it('exports an Exposure on Software with the software as source, and re-exports identically', function (): void {
    $s = stixSoftwareScene();

    $first = exportStix($s->lead);
    $second = exportStix($s->lead);
    $software = stixObject($first['bundle'], 'software', 'name', 'OpenSSH');
    $exposed = array_values(array_filter(stixObjects($first['bundle'], 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'exposed-to' && $r['source_ref'] === $software['id']));

    expect($exposed)->toHaveCount(1)
        ->and($second['raw'])->toBe($first['raw']);
});

it('leaves Software above the ceiling out, with what rests on it', function (): void {
    $s = stixSoftwareScene();
    $s->lead->put(TimelineScene::BASE.'/records/SW-001/markings', ['version' => 1, 'tlp' => 'RED'])->assertOk();

    ['bundle' => $bundle, 'export' => $export] = exportStix($s->lead, ['ceiling' => 'AMBER']);

    expect(stixObjects($bundle, 'software'))->toBe([])
        ->and(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => in_array($r['relationship_type'], ['installed-on'], true)))->toBe([])
        ->and($export['omitted_above_ceiling'])->toBeGreaterThan(0);
});

it('derives one sighting per indicator from its accepted linked Events, with the ceiling and Clock Skew applied', function (): void {
    $s = stixScene();
    TimelineScene::event($s, ['description' => 'Second beacon', 'time' => '2026-11-28T05:00:00Z', 'end_time' => '2026-11-28T06:00:00Z', 'observations' => ['IP-001']]);
    $hidden = TimelineScene::event($s, ['description' => 'Sealed beacon', 'time' => '2026-11-27T01:00:00Z', 'observations' => ['IP-001']]);
    $s->lead->put(TimelineScene::BASE."/records/{$hidden}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk();
    TimelineScene::event($s, ['description' => 'Host only', 'time' => '2026-11-26T01:00:00Z', 'observations' => ['HO-001']]);

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $indicator = stixObjects($bundle, 'indicator')[0];
    $sightings = stixObjects($bundle, 'sighting');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($sightings)->toHaveCount(1)
        ->and($sightings[0]['sighting_of_ref'])->toBe($indicator['id'])
        ->and($sightings[0]['count'])->toBe(2)
        ->and($sightings[0]['first_seen'])->toBe('2026-11-28T02:00:00.000Z')
        ->and($sightings[0]['last_seen'])->toBe('2026-11-28T06:00:00.000Z')
        ->and($sightings[0]['where_sighted_refs'])->toBe([stixObject($bundle, 'identity', 'identity_class', 'organization')['id']])
        ->and($sightings[0])->not->toHaveKey('summary');

    ['bundle' => $raised] = exportStix($s->lead, ['ceiling' => 'RED']);
    expect(stixObjects($raised, 'sighting')[0]['count'])->toBe(3)
        ->and(stixObjects($raised, 'sighting')[0]['object_marking_refs'])->toBe(['marking-definition--e828b379-4e03-4974-9ac4-e53a884c97c1']);
});

it('exports no sighting for Suspicious Verdicts or indicators without linked Events, and none in a Timeline export', function (): void {
    $s = stixScene();
    $s->record('ip_address', ['address' => '198.51.100.99']);
    $s->analyst->post(TimelineScene::BASE.'/observations/IP-003/verdicts', ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    ['bundle' => $bundle] = exportStix($s->lead);

    expect(stixObjects($bundle, 'indicator'))->toHaveCount(2)
        ->and(stixObjects($bundle, 'sighting'))->toHaveCount(1)
        ->and(stixObjects(exportTimelineStix($s)['bundle'], 'sighting'))->toBe([]);
});

it('exports the delivery and C2 relationship types under their STIX names', function (): void {
    $s = stixScene();
    $base = TimelineScene::BASE;
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']];
    $file = $s->record('file', ['name' => 'stage2.exe', 'sha256' => str_repeat('c', 64)]);

    $s->analyst->post("{$base}/relationships", ['type' => 'exfiltrates-to', 'source' => 'HO-001', 'target' => 'IP-001', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/relationships", ['type' => 'drops', 'source' => 'FI-001', 'target' => $file, 'citations' => $cite])->assertCreated();

    ['bundle' => $bundle] = exportStix($s->lead);
    $types = array_column(stixObjects($bundle, 'relationship'), 'relationship_type');

    expect($types)->toContain('exfiltrates-to', 'drops');
});

it('exports the host-activity properties and the Mutex and X.509 observables as valid STIX', function (): void {
    $s = stixScene();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4']];
    $base = TimelineScene::BASE;
    $host = $s->record('host', ['name' => 'ws-07', 'mac_addresses' => ['AA-BB-CC-DD-EE-FF']]);
    $s->record('user_account', ['account_type' => 'windows-domain', 'login' => 'CORP\svc', 'user_id' => 's-1-5-21-1', 'display_name' => 'Service', 'is_privileged' => true, 'is_service_account' => false, 'account_created' => '2026-01-01T00:00:00Z', 'account_last_login' => '2026-11-01T00:00:00Z']);
    $s->record('file', ['name' => 'dropper.dll', 'sha256' => str_repeat('c', 64), 'host' => $host, 'ctime' => '2026-11-28T01:00:00Z', 'mtime' => '2026-11-28T02:00:00Z', 'atime' => '2026-11-28T03:00:00Z', 'mime_type' => 'application/x-msdownload', 'imphash' => str_repeat('d', 32), 'compile_time' => '2026-05-01T00:00:00Z', 'signer' => 'Contoso']);
    $mutex = $s->record('mutex', ['name' => 'Global\Evil', 'host' => $host]);
    $cert = $s->record('x509_certificate', ['sha256' => str_repeat('e', 64), 'sha1' => str_repeat('f', 40), 'serial_number' => '04:00', 'subject' => 'CN=evil.example', 'issuer' => 'CN=Fake CA', 'not_before' => '2026-01-01T00:00:00Z', 'not_after' => '2027-01-01T00:00:00Z', 'subject_alternative_names' => ['evil.example', 'www.evil.example']]);
    $s->analyst->post("{$base}/observations/{$mutex}/verdicts", ['verdict' => 'malicious', 'confidence' => 80, 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/observations/{$cert}/verdicts", ['verdict' => 'malicious', 'confidence' => 70, 'citations' => $cite])->assertCreated();

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $account = stixObject($bundle, 'user-account', 'account_login', 'CORP\svc');
    $file = stixObject($bundle, 'file', 'name', 'dropper.dll');
    $patterns = array_column(stixObjects($bundle, 'indicator'), 'pattern');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($account['user_id'])->toBe('S-1-5-21-1')
        ->and($account['display_name'])->toBe('Service')
        ->and($account['is_privileged'])->toBeTrue()
        ->and($account['is_service_account'])->toBeFalse()
        ->and($account['account_created'])->toBe('2026-01-01T00:00:00.000Z')
        ->and($account['account_last_login'])->toBe('2026-11-01T00:00:00.000Z')
        ->and($file['ctime'])->toBe('2026-11-28T01:00:00.000Z')
        ->and($file['mime_type'])->toBe('application/x-msdownload')
        ->and(Parsed::map(Parsed::map($file, 'extensions'), 'windows-pebinary-ext'))->toBe(['pe_type' => 'dll', 'imphash' => str_repeat('d', 32), 'time_date_stamp' => '2026-05-01T00:00:00Z'])
        ->and(json_encode($file))->not->toContain('Contoso')
        ->and(stixObject($bundle, 'x-imladris-host', 'name', 'ws-07')['mac_addresses'])->toBe(['aa:bb:cc:dd:ee:ff'])
        ->and(stixObject($bundle, 'mutex', 'name', 'Global\Evil')['id'])->toStartWith('mutex--')
        ->and(stixObject($bundle, 'x509-certificate', 'serial_number', '04:00')['hashes'])->toBe(['SHA-256' => str_repeat('e', 64), 'SHA-1' => str_repeat('f', 40)])
        ->and(stixObject($bundle, 'x509-certificate', 'serial_number', '04:00')['id'])->toBe(Ids::standard('x509-certificate', ['hashes' => ['SHA-256' => str_repeat('e', 64)]]))
        ->and(stixObject($bundle, 'x509-certificate', 'serial_number', '04:00')['x509_v3_extensions'])->toBe(['subject_alternative_name' => 'evil.example, www.evil.example'])
        ->and($patterns)->toContain("[mutex:name = 'Global\\\\Evil']", "[x509-certificate:hashes.'SHA-256' = '".str_repeat('e', 64)."']");
    $found = array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'found-on' && $r['source_ref'] === stixObject($bundle, 'mutex', 'name', 'Global\Evil')['id']);
    expect($found)->toHaveCount(1);
});

it('exports an Autonomous System as an SCO keyed by its number, and belongs-to as a relationship', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    $as = $s->record('autonomous_system', ['number' => 64496, 'name' => 'EXAMPLE-NET', 'rir' => 'RIPE NCC']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);
    ObservationScene::relate($ip, $as, 'belongs-to');

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);

    $object = stixObjects($bundle, 'autonomous-system')[0];
    expect(StixSchema::violations($raw))->toBe([])
        ->and($object['number'])->toBe(64496)
        ->and($object['name'])->toBe('EXAMPLE-NET')
        ->and($object['rir'])->toBe('RIPE NCC')
        ->and($object['id'])->toBe(Ids::standard('autonomous-system', ['number' => 64496]))
        ->and(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'belongs-to'))->toHaveCount(1);
});

it('exports infrastructure types as an infrastructure SDO consisting of the observable', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    $s->record('ip_address', ['address' => '198.51.100.7', 'infrastructure_types' => ['command-and-control', 'staging']]);
    $s->record('domain_name', ['name' => 'plain.example']);
    $s->record('ip_address', ['address' => '203.0.113.9', 'infrastructure_types' => ['phishing']], $s->agent);

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);

    $infra = stixObjects($bundle, 'infrastructure');
    $ip = stixObject($bundle, 'ipv4-addr', 'value', '198.51.100.7');
    expect(StixSchema::violations($raw))->toBe([])
        ->and($infra)->toHaveCount(1)
        ->and($infra[0]['infrastructure_types'])->toBe(['command-and-control', 'staging'])
        ->and($infra[0]['name'])->toBe('198.51.100.7')
        ->and($infra[0]['object_marking_refs'])->not->toBeEmpty();
    $consists = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'consists-of'));
    expect($consists)->toHaveCount(1)
        ->and($consists[0]['source_ref'])->toBe($infra[0]['id'])
        ->and($consists[0]['target_ref'])->toBe($ip['id']);
});

it('exports accepted, non-abandoned actions with their claim and progress, and mitigates/remediates to exported targets only', function (): void {
    $s = stixScene();
    ActionScene::action($s, ['name' => 'Patch SMBGhost', 'owner' => 'analyst', 'due' => '2026-12-20', 'description' => 'Apply KB', 'targets' => [['relation' => 'remediates', 'code' => 'EX-001'], ['relation' => 'mitigates', 'code' => 'T1566'], ['relation' => 'remediates', 'code' => 'HO-001'], ['relation' => 'remediates', 'code' => 'HO-002']]]);
    ActionScene::action($s, ['name' => 'Isolate fs-01', 'status' => 'done', 'done_at' => '2026-11-29T01:00:00Z', 'citations' => [['evidence' => 'EV-001', 'locator' => 'ticket 7']]]);
    ActionScene::action($s, ['name' => 'Unproven', 'status' => 'done']);
    ActionScene::action($s, ['name' => 'Dropped', 'status' => 'abandoned']);
    ActionScene::action($s, ['name' => 'Agent plan'], $s->agent);
    ActionScene::action($s, ['name' => 'Secret plan']);
    CourseOfAction::query()->where('name', 'Secret plan')->update(['tlp' => 'RED']);
    Observation::query()->where('code', 'HO-002')->update(['tlp' => 'RED']);

    ['bundle' => $bundle, 'raw' => $raw, 'export' => $export] = exportStix($s->lead);
    expect(StixSchema::violations($raw))->toBe([]);

    $actions = stixObjects($bundle, 'course-of-action');
    expect(array_column($actions, 'name'))->toEqualCanonicalizing(['Patch SMBGhost', 'Isolate fs-01'])->and($export['omitted_above_ceiling'])->toBeGreaterThanOrEqual(1);
    $byName = array_column($actions, null, 'name');
    $patch = $byName['Patch SMBGhost'];
    $ext = Parsed::map($patch, 'extensions');
    $progress = Parsed::map($ext, Extensions::id(Extensions::COURSE_OF_ACTION));
    expect($patch['description'])->toBe('Apply KB')->and($progress)->toMatchArray(['extension_type' => 'property-extension', 'status' => 'planned', 'due' => '2026-12-20'])->and($progress)->not->toHaveKey('owner')
        ->and(Parsed::map($ext, Extensions::id(Extensions::CLAIM))['code'])->toBe('CA-001');
    $done = Parsed::map(Parsed::map($byName['Isolate fs-01'], 'extensions'), Extensions::id(Extensions::COURSE_OF_ACTION));
    expect($done['done_at'])->toBe('2026-11-29T01:00:00.000Z');

    $rels = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['source_ref'] === $patch['id']));
    $types = array_map(static fn (array $r): string => Parsed::str($r, 'relationship_type'), $rels);
    sort($types);
    expect($types)->toBe(['mitigates', 'remediates', 'remediates']);
    $targets = array_column(stixObjects($bundle), 'type', 'id');
    expect(array_unique(array_map(static fn (array $r): string => Parsed::str($targets, Parsed::str($r, 'target_ref')), $rels)))->toEqualCanonicalizing(['vulnerability', 'attack-pattern', 'x-imladris-host']);
});

it('names an action owner only when individuals are named', function (): void {
    $s = stixScene();
    ActionScene::action($s, ['name' => 'Owned', 'owner' => 'analyst']);

    ['bundle' => $named] = exportStix($s->lead, ['name_individuals' => true]);
    $progress = Parsed::map(Parsed::map(stixObjects($named, 'course-of-action')[0], 'extensions'), Extensions::id(Extensions::COURSE_OF_ACTION));
    expect(Parsed::str($progress, 'owner'))->not->toBe('');
});

it('exports a Registry Key as a valid windows-registry-key with one value, found on its Host', function (): void {
    $s = stixScene();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4']];
    $host = $s->record('host', ['name' => 'ws-07']);
    $run = 'HKLM\Software\Microsoft\Windows\CurrentVersion\Run';
    $withValue = $s->record('registry_key', ['host' => $host, 'key' => $run, 'value_name' => 'Updater', 'value_data' => 'c:\evil.exe', 'data_type' => 'REG_SZ', 'modified_time' => '2026-11-28T02:00:00Z']);
    $s->record('registry_key', ['host' => $host, 'key' => $run]);
    $s->analyst->post(TimelineScene::BASE."/observations/{$withValue}/verdicts", ['verdict' => 'malicious', 'confidence' => 80, 'citations' => $cite])->assertCreated();

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $keys = stixObjects($bundle, 'windows-registry-key');
    $valued = array_values(array_filter($keys, static fn (array $k): bool => isset($k['values'])));
    $found = array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'found-on' && is_string($r['source_ref']) && str_starts_with($r['source_ref'], 'windows-registry-key--'));

    expect(StixSchema::violations($raw))->toBe([])
        ->and($keys)->toHaveCount(2)
        ->and($valued)->toHaveCount(1)
        ->and($valued[0]['key'])->toBe('HKEY_LOCAL_MACHINE\Software\Microsoft\Windows\CurrentVersion\Run')
        ->and($valued[0]['values'])->toBe([['name' => 'Updater', 'data' => 'c:\evil.exe', 'data_type' => 'REG_SZ']])
        ->and($valued[0]['modified_time'])->toBe('2026-11-28T02:00:00.000Z')
        ->and($keys[0]['id'])->not->toBe($keys[1]['id'])
        ->and($found)->toHaveCount(2)
        ->and(array_column(stixObjects($bundle, 'indicator'), 'pattern'))->toContain("[windows-registry-key:key = 'HKEY_LOCAL_MACHINE\\\\Software\\\\Microsoft\\\\Windows\\\\CurrentVersion\\\\Run' AND windows-registry-key:values[*].name = 'Updater']");
});

it('exports Malware and Tools only when an exported claim links to them, keeping their stix_id, with sample-of, uses and indicates relationships', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $cite = [['evidence' => 'EV-001', 'locator' => 'sandbox']];
    $base = TimelineScene::BASE;
    foreach ([['malware', 'Cobalt Strike', 'S0154', true], ['tool', 'PsExec', 'S0029', true], ['malware', 'Qakbot', null, false], ['malware', 'Unlinked', null, true]] as [$kind, $name, $id, $family]) {
        $s->lead->post('/api/reference-data', ['kind' => $kind, 'name' => $name, ...($id === null ? [] : ['external_id' => $id]), 'attributes' => $kind === 'malware' ? ['is_family' => $family, 'malware_types' => ['remote-access-trojan'], 'aliases' => ['Beacon']] : ['tool_types' => ['remote-access']]])->assertCreated();
    }
    $s->lead->post('/api/reference-data/REF-MA-0003/relations', ['type' => 'variant-of', 'target' => 'REF-MA-0001'])->assertCreated();
    ReferenceItem::query()->where('external_id', 'S0154')->update(['stix_id' => 'malware--1b6b5d9c-7f5e-4c0e-9f6a-2d1f3b8a9c11']);

    $file = $s->record('file', ['name' => 'beacon.exe', 'sha256' => str_repeat('a', 64)]);
    $other = $s->record('file', ['name' => 'dropper.exe', 'sha256' => str_repeat('b', 64)]);
    $actor = $s->record('threat_actor', ['name' => 'HERON-7']);
    $s->analyst->post("{$base}/observations/{$file}/verdicts", ['verdict' => 'malicious', 'confidence' => 90, 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/reference-links", ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0154', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/reference-links", ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0029', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/reference-links", ['type' => 'sample-of', 'source' => $other, 'reference' => 'REF-MA-0002', 'citations' => $cite])->assertCreated();
    $s->analyst->post("{$base}/reference-links", ['type' => 'uses', 'source' => $actor, 'reference' => 'S0154', 'citations' => $cite])->assertCreated();
    TimelineScene::event($s, ['description' => 'Beacon launched', 'time' => '2026-11-28T02:00:00Z', 'software' => ['S0029'], 'citations' => $cite]);
    $s->agent->post("{$base}/reference-links", ['type' => 'sample-of', 'source' => $other, 'reference' => 'S0154', 'citations' => $cite])->assertCreated()->assertJsonPath('review_state', 'proposed');

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);

    $malware = array_column(stixObjects($bundle, 'malware'), null, 'name');
    $tool = stixObject($bundle, 'tool', 'name', 'PsExec');
    $relationships = stixObjects($bundle, 'relationship');
    $of = static fn (string $type): array => array_values(array_filter($relationships, static fn (array $r): bool => $r['relationship_type'] === $type));
    $strike = $malware['Cobalt Strike'];
    expect(StixSchema::violations($raw))->toBe([])
        ->and(array_keys($malware))->toBe(['Cobalt Strike', 'Qakbot'])
        ->and($strike['id'])->toBe('malware--1b6b5d9c-7f5e-4c0e-9f6a-2d1f3b8a9c11')
        ->and($strike['is_family'])->toBeTrue()->and($malware['Qakbot']['is_family'])->toBeFalse()
        ->and($malware['Qakbot']['id'])->toBe(Ids::own('malware', 'qakbot'))
        ->and($strike['malware_types'])->toBe(['remote-access-trojan'])
        ->and(Parsed::rows($strike, 'external_references')[0])->toBe(['source_name' => 'mitre-attack', 'external_id' => 'S0154'])
        ->and($tool['tool_types'])->toBe(['remote-access'])
        ->and($of('variant-of'))->toBe([])
        ->and(array_column($of('sample-of'), 'target_ref'))->toEqualCanonicalizing([$strike['id'], $tool['id'], $malware['Qakbot']['id']])
        ->and(array_unique(array_map(Parsed::str(...), $of('sample-of'), array_fill(0, count($of('sample-of')), 'source_ref'))))->toHaveCount(2)
        ->and(array_column($of('uses'), 'target_ref'))->toContain($strike['id'], $tool['id']);
    $indicates = $of('indicates');
    expect($indicates)->toHaveCount(1)
        ->and($indicates[0]['target_ref'])->toBe($strike['id'])
        ->and($indicates[0]['source_ref'])->toBe(stixObjects($bundle, 'indicator')[0]['id']);
});

it('exports a flow as a valid network-traffic with src_ref and dst_ref, dropping an end that does not leave', function (): void {
    $s = stixScene();
    $src = $s->record('ip_address', ['address' => '192.0.2.10']);
    $dst = $s->record('ip_address', ['address' => '192.0.2.11']);
    $s->record('network_traffic', ['src' => $src, 'dst' => $dst, 'src_port' => 51514, 'dst_port' => 443, 'protocols' => ['ipv4', 'tcp'], 'start' => '2026-11-28T01:00:00Z', 'end' => '2026-11-28T01:00:09Z', 'bytes_out' => 10, 'bytes_in' => 20]);

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $flows = stixObjects($bundle, 'network-traffic');
    $addresses = array_column(stixObjects($bundle, 'ipv4-addr'), 'id', 'value');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($flows)->toHaveCount(1)
        ->and($flows[0]['src_ref'])->toBe($addresses['192.0.2.10'])
        ->and($flows[0]['dst_ref'])->toBe($addresses['192.0.2.11'])
        ->and($flows[0]['protocols'])->toBe(['ipv4', 'tcp'])
        ->and($flows[0]['src_byte_count'])->toBe(10)
        ->and($flows[0]['dst_byte_count'])->toBe(20);
});

it('exports a URL as a valid url SCO and a Malicious Verdict on it as an indicator pattern', function (): void {
    $s = stixScene();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4']];
    $url = $s->record('url', ['value' => 'HTTPS://Evil.example:443/a?x=\'1\'#f', 'infrastructure_types' => ['phishing']]);
    $s->analyst->post(TimelineScene::BASE."/observations/{$url}/verdicts", ['verdict' => 'malicious', 'confidence' => 80, 'citations' => $cite])->assertCreated();

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $urls = stixObjects($bundle, 'url');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($urls)->toHaveCount(1)
        ->and($urls[0]['value'])->toBe("https://evil.example/a?x='1'")
        ->and($urls[0]['id'])->toBe(Ids::standard('url', ['value' => "https://evil.example/a?x='1'"]))
        ->and(array_column(stixObjects($bundle, 'indicator'), 'pattern'))->toContain("[url:value = 'https://evil.example/a?x=\\'1\\'']")
        ->and(stixObjects($bundle, 'infrastructure'))->toHaveCount(1);
});

it('drops a flow end above the ceiling and leaves out a flow with neither end, counting it', function (): void {
    $s = stixScene();
    $red = static function (ObservationScene $s, string $code): void {
        $s->lead->put(TimelineScene::BASE."/records/{$code}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk();
    };
    $src = $s->record('ip_address', ['address' => '192.0.2.10']);
    $dst = $s->record('ip_address', ['address' => '192.0.2.11']);
    $other = $s->record('ip_address', ['address' => '192.0.2.12']);
    $s->record('network_traffic', ['src' => $src, 'dst' => $dst, 'dst_port' => 443, 'protocols' => ['tcp'], 'start' => '2026-11-28T01:00:00Z']);
    $s->record('network_traffic', ['src' => $other, 'dst' => $src, 'dst_port' => 80, 'protocols' => ['tcp'], 'start' => '2026-11-28T01:00:00Z']);
    $red($s, $src);

    ['bundle' => $bundle, 'raw' => $raw, 'export' => $export] = exportStix($s->lead);
    $flows = stixObjects($bundle, 'network-traffic');
    $addresses = array_column(stixObjects($bundle, 'ipv4-addr'), 'id', 'value');
    $byPort = array_column($flows, null, 'dst_port');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($flows)->toHaveCount(2)
        ->and($byPort[443])->not->toHaveKey('src_ref')
        ->and($byPort[443]['dst_ref'])->toBe($addresses['192.0.2.11'])
        ->and($byPort[80])->not->toHaveKey('dst_ref')
        ->and($byPort[80]['src_ref'])->toBe($addresses['192.0.2.12'])
        ->and($export['omitted_above_ceiling'])->toBe(1);

    $red($s, $dst);
    $red($s, $other);
    ['bundle' => $closed, 'raw' => $closedRaw, 'export' => $closedExport] = exportStix($s->lead);

    expect(StixSchema::violations($closedRaw))->toBe([])
        ->and(stixObjects($closed, 'network-traffic'))->toBe([])
        ->and($closedExport['omitted_above_ceiling'])->toBe(5);
});

it('exports an Email Message as a valid email-message with addresses and a multipart attachment, and an email-addr pattern', function (): void {
    $s = stixScene();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4']];
    $from = $s->record('email_address', ['value' => 'a@evil.example', 'display_name' => 'Mallory']);
    $to = $s->record('email_address', ['value' => 'x@corp.example']);
    $file = $s->record('file', ['name' => 'inv.exe', 'sha256' => hash('sha256', 'inv'), 'mime_type' => 'application/x-dosexec']);
    $s->record('email_message', ['from' => $from, 'sender' => $from, 'to' => [$to], 'cc' => [$to], 'attachments' => [$file], 'message_id' => '<m1@evil.example>', 'subject' => 'Invoice', 'date' => '2026-11-28T02:00:00Z', 'received_lines' => ['from a by b']]);
    $s->analyst->post(TimelineScene::BASE."/observations/{$from}/verdicts", ['verdict' => 'malicious', 'confidence' => 80, 'citations' => $cite])->assertCreated();

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $addresses = array_column(stixObjects($bundle, 'email-addr'), null, 'value');
    $messages = stixObjects($bundle, 'email-message');
    $fileId = stixObjects($bundle, 'file')[0]['id'];

    expect(StixSchema::violations($raw))->toBe([])
        ->and($addresses)->toHaveCount(2)
        ->and($addresses['a@evil.example']['display_name'])->toBe('Mallory')
        ->and($messages)->toHaveCount(1)
        ->and($messages[0]['is_multipart'])->toBeTrue()
        ->and($messages[0]['from_ref'])->toBe($addresses['a@evil.example']['id'])
        ->and($messages[0]['sender_ref'])->toBe($addresses['a@evil.example']['id'])
        ->and($messages[0]['to_refs'])->toBe([$addresses['x@corp.example']['id']])
        ->and($messages[0]['message_id'])->toBe('m1@evil.example')
        ->and($messages[0]['received_lines'])->toBe(['from a by b'])
        ->and($messages[0]['body_multipart'])->toBe([['content_type' => 'application/x-dosexec', 'content_disposition' => 'attachment', 'body_raw_ref' => $fileId]])
        ->and(array_column(stixObjects($bundle, 'indicator'), 'pattern'))->toContain("[email-addr:value = 'a@evil.example']");
});

it('drops Email Message references that do not leave, and omits a message left with neither sender nor message id', function (): void {
    $s = stixScene();
    $from = $s->record('email_address', ['value' => 'a@evil.example']);
    $to = $s->record('email_address', ['value' => 'x@corp.example']);
    $s->record('email_message', ['from' => $from, 'to' => [$to], 'subject' => 'no id']);
    $s->record('email_message', ['from' => $to, 'message_id' => 'kept@x']);
    Observation::query()->where('code', $from)->update(['review_state' => ReviewState::Proposed]);

    ['bundle' => $bundle, 'raw' => $raw, 'export' => $export] = exportStix($s->lead);
    $messages = stixObjects($bundle, 'email-message');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($messages)->toHaveCount(1)
        ->and($export['omitted_above_ceiling'])->toBe(1)
        ->and($messages[0]['message_id'])->toBe('kept@x')
        ->and($messages[0])->toHaveKey('from_ref')
        ->and($messages[0]['is_multipart'])->toBeFalse();
});

it('exports Processes as process SCOs whose references resolve, dropping those that do not leave', function (): void {
    $s = stixScene();
    $host = $s->record('host', ['name' => 'px-01']);
    $image = $s->record('file', ['name' => 'cmd.exe', 'sha256' => str_repeat('9', 64), 'host' => $host]);
    $user = $s->record('user_account', ['account_type' => 'unix', 'login' => 'proc-alice']);
    $parent = $s->record('process', ['host' => $host, 'process_guid' => 'p0', 'pid' => 10, 'command_line' => 'explorer.exe']);
    $s->record('process', ['host' => $host, 'process_guid' => 'P1', 'pid' => 11, 'created_time' => '2026-11-28T01:00:00Z', 'cwd' => 'C:\\', 'command_line' => 'cmd.exe /c x', 'integrity_level' => 'High', 'image' => $image, 'user' => $user, 'parent' => $parent]);
    $proposed = $s->record('process', ['host' => $host, 'process_guid' => 'P2'], $s->agent);
    $s->record('process', ['host' => $host, 'process_guid' => 'P3', 'pid' => 13, 'command_line' => 'p3.exe', 'parent' => $proposed]);

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);
    $process = stixObject($bundle, 'process', 'command_line', 'cmd.exe /c x');
    $ids = array_column(stixObjects($bundle, 'process'), 'id');

    expect(StixSchema::violations($raw))->toBe([])
        ->and($process['id'])->toStartWith('process--')
        ->and($process['image_ref'])->toBe(stixObject($bundle, 'file', 'name', 'cmd.exe')['id'])
        ->and($process['creator_user_ref'])->toBe(stixObject($bundle, 'user-account', 'account_login', 'proc-alice')['id'])
        ->and($process['parent_ref'])->toBe(stixObject($bundle, 'process', 'command_line', 'explorer.exe')['id'])
        ->and(array_key_exists('parent_ref', stixObject($bundle, 'process', 'command_line', 'p3.exe')))->toBeFalse()
        ->and($ids)->toHaveCount(3)
        ->and(json_encode($process))->toContain('"process_guid":"P1"', '"integrity_level":"High"');
    $found = array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['relationship_type'] === 'found-on' && $r['source_ref'] === $process['id']);
    expect($found)->toHaveCount(1);
});

it('synthesises canonical patterns for the ADR 0029 kinds and a hash OR group for Files', function (): void {
    $observables = (new ReflectionClass(Observables::class))->newInstanceWithoutConstructor();
    $make = static fn (Kind $kind, array $details): Observation => (new Observation)->forceFill(['kind' => $kind, 'details' => $details]);
    $pattern = static fn (Kind $kind, array $details): ?string => $observables->pattern($make($kind, $details));

    expect($pattern(Kind::Process, ['command_line' => 'powershell -enc AAA']))->toBe("[process:command_line = 'powershell -enc AAA']")
        ->and($pattern(Kind::Process, ['pid' => 4]))->toBeNull()
        ->and($pattern(Kind::RegistryKey, ['key' => 'HKEY_LOCAL_MACHINE\Run', 'value_name' => '']))->toBe("[windows-registry-key:key = 'HKEY_LOCAL_MACHINE\\\\Run']")
        ->and($pattern(Kind::RegistryKey, ['key' => 'HKEY_LOCAL_MACHINE\Run', 'value_name' => 'Updater']))->toBe("[windows-registry-key:key = 'HKEY_LOCAL_MACHINE\\\\Run' AND windows-registry-key:values[*].name = 'Updater']")
        ->and($pattern(Kind::Url, ['value' => "http://e.example/a'b"]))->toBe("[url:value = 'http://e.example/a\\'b']")
        ->and($pattern(Kind::EmailAddress, ['value' => 'a@e.example']))->toBe("[email-addr:value = 'a@e.example']")
        ->and($pattern(Kind::File, ['sha256' => str_repeat('a', 64), 'sha1' => str_repeat('b', 40), 'md5' => str_repeat('c', 32), 'name' => 'x.exe']))
        ->toBe("[file:hashes.'SHA-256' = '".str_repeat('a', 64)."' OR file:hashes.'SHA-1' = '".str_repeat('b', 40)."' OR file:hashes.MD5 = '".str_repeat('c', 32)."']")
        ->and($pattern(Kind::File, ['name' => 'x.exe']))->toBe("[file:name = 'x.exe']");
});

it('exports an accepted, Supported Indicator once, with based-on and indicates to exported objects, in place of the synthesised one', function (): void {
    $s = stixScene();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 9']];
    IndicatorScene::indicator($s, [
        'name' => 'C2 address', 'pattern' => "[ ipv4-addr:value = '198.51.100.7' ]", 'valid_until' => '2999-01-01T00:00:00Z', 'indicator_types' => ['malicious-activity', 'attribution'],
        'kill_chain_phases' => ['command-and-control'], 'citations' => $cite,
        'links' => [['relation' => 'based-on', 'code' => 'IP-001'], ['relation' => 'indicates', 'code' => 'TA-001'], ['relation' => 'indicates', 'code' => 'T1566'], ['relation' => 'based-on', 'code' => 'IP-002']],
    ]);
    IndicatorScene::indicator($s, ['name' => 'Rule', 'pattern_type' => 'sigma', 'pattern' => 'title: x', 'citations' => $cite]);
    IndicatorScene::indicator($s, ['name' => 'No evidence', 'pattern' => "[domain-name:value = 'none.example']"]);
    IndicatorScene::indicator($s, ['name' => 'Agent rule', 'pattern' => "[domain-name:value = 'agent.example']", 'citations' => $cite], $s->agent);

    ['bundle' => $bundle, 'raw' => $raw] = exportStix($s->lead);

    expect(StixSchema::violations($raw))->toBe([]);
    $indicators = stixObjects($bundle, 'indicator');
    $byName = array_column($indicators, null, 'name');
    expect(array_column($indicators, 'name'))->toEqualCanonicalizing(['C2 address', 'Rule'])
        ->and(array_column($indicators, 'pattern'))->toContain("[ipv4-addr:value = '198.51.100.7']")
        ->and($byName['C2 address']['id'])->toBe(Ids::own('indicator', "[ipv4-addr:value = '198.51.100.7']"))
        ->and($byName['C2 address']['valid_until'])->toBe('2999-01-01T00:00:00.000Z')
        ->and($byName['C2 address']['indicator_types'])->toBe(['malicious-activity', 'attribution'])
        ->and($byName['C2 address']['kill_chain_phases'])->toBe([['kill_chain_name' => 'mitre-attack', 'phase_name' => 'command-and-control']])
        ->and(Parsed::map(Parsed::map($byName['C2 address'], 'extensions'), Extensions::id(Extensions::CLAIM))['code'])->toBe('IN-001')
        ->and($byName['Rule']['pattern_type'])->toBe('sigma')
        ->and($byName['Rule']['id'])->toBe(Ids::own('indicator', 'sigma|title: x'));

    $targets = array_column(stixObjects($bundle), 'type', 'id');
    $rels = array_values(array_filter(stixObjects($bundle, 'relationship'), static fn (array $r): bool => $r['source_ref'] === $byName['C2 address']['id']));
    $kinds = array_map(static fn (array $r): string => Parsed::str($r, 'relationship_type').'>'.Parsed::str($targets, Parsed::str($r, 'target_ref')), $rels);
    sort($kinds);
    expect($kinds)->toBe(['based-on>ipv4-addr', 'indicates>attack-pattern', 'indicates>threat-actor']);
});

it('leaves out an Indicator above the ceiling or based on an Observation above it, and counts it', function (): void {
    $s = stixScene();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 9']];
    IndicatorScene::indicator($s, ['name' => 'Based on red', 'pattern' => "[domain-name:value = 'evil.example']", 'citations' => $cite, 'links' => [['relation' => 'based-on', 'code' => 'DN-001']]]);
    IndicatorScene::indicator($s, ['name' => 'Red itself', 'pattern' => "[domain-name:value = 'x.example']", 'citations' => $cite]);
    IndicatorScene::indicator($s, ['name' => 'Fine', 'pattern' => "[domain-name:value = 'ok.example']", 'citations' => $cite]);
    Observation::query()->where('code', 'DN-001')->update(['tlp' => 'RED']);
    Indicator::query()->where('name', 'Red itself')->update(['tlp' => 'RED']);

    ['bundle' => $bundle, 'raw' => $raw, 'export' => $export] = exportStix($s->lead);

    $names = array_values(array_filter(array_column(stixObjects($bundle, 'indicator'), 'name'), static fn (mixed $n): bool => ! str_starts_with(Parsed::str(['n' => $n], 'n'), 'Malicious:')));
    expect(StixSchema::violations($raw))->toBe([])
        ->and($names)->toBe(['Fine'])
        ->and($export['omitted_above_ceiling'])->toBeGreaterThanOrEqual(3);
});

it('does not synthesise an indicator from a Verdict when the stored Indicator with the same pattern was withheld by the ceiling', function (): void {
    $s = stixScene();
    IndicatorScene::indicator($s, ['name' => 'Held back', 'pattern' => "[ipv4-addr:value = '198.51.100.7']", 'citations' => [['evidence' => 'EV-001', 'locator' => 'line 9']], 'links' => [['relation' => 'based-on', 'code' => 'DN-001']]]);
    Observation::query()->where('code', 'DN-001')->update(['tlp' => 'RED']);

    ['bundle' => $bundle] = exportStix($s->lead);

    expect(array_column(stixObjects($bundle, 'indicator'), 'pattern'))->not->toContain("[ipv4-addr:value = '198.51.100.7']");
});

it('labels objects with the Category and only exportable Tags, and omits labels when there are none', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    $admin = Api::as(Principal::factory()->admin()->create(['username' => 'k.mensah']));
    $admin->post('/api/settings/tags', ['name' => 'legal-hold', 'exportable' => true])->assertCreated();
    $host = $s->record('host', ['name' => 'fs-01', 'category' => 'server']);
    $plain = $s->record('host', ['name' => 'fs-02']);
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'legal-hold'])->assertOk();
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'internal-note'])->assertOk();
    $event = TimelineScene::event($s, ['description' => 'Logon', 'observations' => [$host], 'category' => 'detection']);
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'legal-hold'])->assertOk();
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'internal-note'])->assertOk();

    ['raw' => $raw, 'bundle' => $bundle] = exportStix($s->lead);

    $labelled = array_values(array_filter(stixObjects($bundle), static fn (array $o): bool => isset($o['labels'])));
    expect($labelled)->not->toBe([]);
    foreach ($labelled as $object) {
        expect($object['labels'])->not->toBe([])->and($object['labels'])->not->toContain('internal-note');
    }
    $labels = [];
    foreach ($labelled as $object) {
        $labels = [...$labels, ...array_map(static fn (mixed $l): string => is_string($l) ? $l : '', (array) $object['labels'])];
    }
    expect($labels)->toContain('legal-hold')->and($labels)->toContain('detection');
    expect($raw)->not->toContain('internal-note')->and(StixSchema::violations($raw))->toBe([]);
    foreach (stixObjects($bundle) as $object) {
        expect($object['labels'] ?? ['x'])->not->toBe([]);
    }
});
