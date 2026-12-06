<?php

declare(strict_types=1);

use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Findings\Finding;
use App\Incidents\Incident;
use App\Jobs\GenerateBundleExport;
use App\Models\Principal;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Api;
use Tests\Support\IndicatorScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;
use Tests\Support\TimelineScene;

const BUNDLES = TimelineScene::BASE.'/bundle-exports';

/** One of everything the bundle carries, in states the importer has to preserve. */
function bundleScene(): ObservationScene
{
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    ObservationScene::evidence('EV-002');
    $evidence = Evidence::query()->where('code', 'EV-002')->firstOrFail();
    NamedMember::query()->create(['incident_id' => $evidence->incident_id, 'evidence_id' => $evidence->id, 'principal_id' => Principal::query()->where('username', 'lead')->firstOrFail()->id, 'author_id' => $evidence->author_id]);
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']];

    $host = $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'dc-01']);
    $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $host, 'product' => 'OpenSSH']);
    $actor = $s->record('threat_actor', ['name' => 'HERON-7']);
    $s->record('ip_address', ['address' => '203.0.113.9'], $s->agent);
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    $s->analyst->post(TimelineScene::BASE.'/relationships', ['type' => 'related-to', 'source' => 'HO-001', 'target' => 'HO-002', 'description' => 'same subnet', 'citations' => $cite])->assertCreated();
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/verdicts", ['verdict' => 'suspicious', 'confidence' => 60, 'citations' => $cite])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/reference-links', ['type' => 'uses', 'source' => $actor, 'reference' => 'T1566', 'citations' => $cite])->assertCreated();
    TimelineScene::skew($s, $host, 60)->assertOk();
    $event = TimelineScene::event($s, [
        'description' => 'Logon', 'time' => '2026-11-28T02:00:00Z', 'original_timestamp' => '28/11 04:00', 'source_zone' => '+02:00',
        'observations' => [$host], 'threat_actors' => [$actor], 'attack_patterns' => ['T1566'], 'citations' => $cite,
    ]);
    TimelineScene::event($s, ['description' => 'Beacon', 'time' => '2026-11-28T03:00:00Z'], $s->agent);

    $finding = static fn (string $statement, array $citations) => $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => $statement, 'narrative' => 'n', 'confidence' => 80, 'citations' => $citations])->assertCreated();
    $finding('Backup account used', [['target' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']]);
    $finding('Chain', [['target' => 'RL-001'], ['target' => $event], ['target' => 'FD-001']]);
    $finding('Sealed', [['target' => 'EV-002', 'locator' => 'secret line', 'excerpt' => 'secret']]);
    $finding('Doubtful', [['target' => 'EV-001']]);
    $s->analyst->post(TimelineScene::BASE.'/reference-links', ['type' => 'uses', 'source' => 'FD-001', 'reference' => 'T1566', 'citations' => $cite])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/actions', ['name' => 'Isolate fs-01', 'status' => 'done', 'done_at' => '2026-11-29T01:00:00Z', 'due' => '2026-12-01', 'confidence' => 80, 'owner' => 'analyst', 'citations' => $cite,
        'targets' => [['relation' => 'remediates', 'code' => $host], ['relation' => 'mitigates', 'code' => 'T1566']]])->assertCreated();
    $s->agent->post(TimelineScene::BASE.'/actions', ['name' => 'Rebuild dc-01'])->assertCreated();
    IndicatorScene::indicator($s, [
        'name' => 'Beacon', 'pattern' => "[domain-name:value = 'evil.example']", 'valid_until' => '2999-01-01T00:00:00Z', 'indicator_types' => ['malicious-activity'], 'kill_chain_phases' => ['command-and-control'], 'confidence' => 70,
        'links' => [['relation' => 'based-on', 'code' => $host], ['relation' => 'indicates', 'code' => $actor], ['relation' => 'indicates', 'code' => 'T1566']], 'citations' => $cite,
    ]);
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Containment complete', 'narrative' => 'n', 'citations' => [['target' => 'CA-001'], ['target' => 'IN-001']]])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/review/FD-004/reject', ['reason' => 'wrong'])->assertOk();
    Finding::query()->where('code', 'FD-001')->update(['tlp' => 'RED']);
    $s->analyst->post(TimelineScene::BASE.'/observations/HO-001/tags', ['name' => 'crown-jewel'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/findings/FD-001/tags', ['name' => 'triage'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/events/EVT-001/tags', ['name' => 'triage'])->assertOk();
    $s->analyst->patch(TimelineScene::BASE.'/observations/HO-001', ['version' => 1, 'category' => 'server'])->assertOk();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'contained', 'version' => 1])->assertOk();

    return $s;
}

/** @return array<string, mixed> the downloaded bundle */
function exportBundle(Api $as, string $incident = 'INC-0001'): array
{
    $id = Json::string($as->post("/api/incidents/{$incident}/bundle-exports")->assertStatus(202), 'id');
    app()->call([new GenerateBundleExport($id), 'handle']);

    return Parsed::decode((string) $as->get("/api/incidents/{$incident}/bundle-exports/{$id}/download")->assertOk()->getContent());
}

/**
 * @param  array<string, mixed>  $bundle
 * @return list<array<string, mixed>>
 */
function bundleRecords(array $bundle, ?string $type = null): array
{
    $records = Parsed::rows($bundle, 'records');

    return $type === null ? $records : array_values(array_filter($records, static fn (array $r): bool => $r['type'] === $type));
}

/** A second Incident with the same Evidence uploaded, the way a person would before importing a bundle. */
function importTarget(ObservationScene $s): void
{
    $s->lead->post('/api/incidents', ['title' => 'Restored'])->assertCreated()->assertJsonPath('code', 'INC-0002');
    $target = Incident::query()->where('code', 'INC-0002')->firstOrFail();
    foreach (Evidence::query()->where('incident_id', '!=', $target->id)->get() as $item) {
        $copy = $item->replicate(['id', 'version', 'created_at', 'updated_at']);
        $copy->incident_id = $target->id;
        $copy->save();
    }
}

it('exports a Lead\'s whole Incident as a bundle that imports cleanly into a new Incident and exports the same again', function (): void {
    $s = bundleScene();
    $bundle = exportBundle($s->lead);

    $types = array_count_values(array_map(static fn (array $r): string => Parsed::str($r, 'type'), bundleRecords($bundle)));
    expect($bundle['bundle_version'])->toBe('2.1')->and($types)->toBe(['observation' => 5, 'clock_skew' => 1, 'event' => 2, 'relationship' => 1, 'verdict' => 1, 'reference_link' => 3, 'course_of_action' => 2, 'indicator' => 1, 'finding' => 5]);
    $text = json_encode($bundle);
    expect(is_string($text) && (str_contains($text, 'incident_status') || str_contains($text, 'contained')))->toBeFalse();

    expect(bundleRecords($bundle, 'observation')[0])->toMatchArray(['tags' => ['crown-jewel'], 'category' => 'server'])->and(bundleRecords($bundle, 'finding')[0]['tags'])->toBe(['triage']);

    importTarget($s);
    $imported = $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertCreated();
    expect(Json::string($imported, 'batch.status'))->toBe('succeeded')->and($imported->json('batch.created'))->toBe(count(bundleRecords($bundle)));

    $again = exportBundle($s->lead, 'INC-0002');
    expect(bundleRecords($again))->toBe(bundleRecords($bundle));
    $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertOk()->assertJsonPath('already_imported', true);
});

it('carries actions with status, targets, Citations and their Review State, but not the owner', function (): void {
    $s = bundleScene();
    $actions = array_column(bundleRecords(exportBundle($s->lead), 'course_of_action'), null, 'name');

    expect($actions['Isolate fs-01'])->toMatchArray(['status' => 'done', 'done_at' => '2026-11-29T01:00:00Z', 'due' => '2026-12-01', 'confidence' => 80, 'review_state' => 'accepted', 'tlp' => 'AMBER'])
        ->and($actions['Isolate fs-01'])->not->toHaveKey('owner')
        ->and($actions['Isolate fs-01']['targets'])->toBe([['relation' => 'remediates', 'code' => 'x:HO-001'], ['relation' => 'mitigates', 'code' => 'T1566']])
        ->and(Parsed::rows($actions['Isolate fs-01'], 'citations')[0]['evidence'])->toBe('EV-001')
        ->and($actions['Rebuild dc-01'])->toMatchArray(['review_state' => 'proposed', 'status' => 'planned']);
});

it('carries Indicators with pattern, window, links by bundle id or code, and Citations', function (): void {
    $s = bundleScene();
    $bundle = exportBundle($s->lead);
    $indicator = bundleRecords($bundle, 'indicator')[0];

    expect($indicator)->toMatchArray(['name' => 'Beacon', 'pattern_type' => 'stix', 'pattern' => "[domain-name:value = 'evil.example']", 'pattern_version' => '2.1', 'valid_until' => '2999-01-01T00:00:00Z',
        'indicator_types' => ['malicious-activity'], 'kill_chain_phases' => ['command-and-control'], 'confidence' => 70, 'based_on' => ['x:HO-001'], 'indicates' => ['x:TA-001', 'T1566'], 'review_state' => 'accepted'])
        ->and(Parsed::rows($indicator, 'citations')[0]['evidence'])->toBe('EV-001');
    $finding = array_column(bundleRecords($bundle, 'finding'), null, 'statement')['Containment complete'];
    expect(array_column(Parsed::rows($finding, 'citations'), 'target'))->toContain($indicator['id']);
});

it('keeps Review States and markings, and never loosens one', function (): void {
    $s = bundleScene();
    $bundle = exportBundle($s->lead);

    $findings = array_column(bundleRecords($bundle, 'finding'), null, 'statement');
    expect($findings['Backup account used'])->toMatchArray(['tlp' => 'RED'])
        ->and($findings['Chain'])->toMatchArray(['tlp' => 'AMBER', 'pap' => 'AMBER', 'review_state' => 'accepted'])
        ->and($findings['Doubtful'])->toMatchArray(['review_state' => 'rejected']);
    $ip = array_values(array_filter(bundleRecords($bundle, 'observation'), static fn (array $r): bool => Parsed::str(Parsed::map($r, 'data'), 'kind') === 'ip_address'))[0];
    $beacon = array_column(bundleRecords($bundle, 'event'), null, 'description')['Beacon'];
    expect($ip['review_state'])->toBe('proposed')->and($beacon['review_state'])->toBe('proposed');

    importTarget($s);
    $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertCreated();
    expect(Finding::query()->where('statement', 'Backup account used')->orderByDesc('code')->firstOrFail()->tlp?->value)->toBe('RED');
});

it('withholds Restricted Evidence and its Citations entirely, and reports how many', function (): void {
    $s = bundleScene();
    $id = Json::string($s->lead->post(BUNDLES)->assertStatus(202), 'id');
    app()->call([new GenerateBundleExport($id), 'handle']);
    $bundle = Parsed::decode((string) $s->lead->get(BUNDLES."/{$id}/download")->assertOk()->getContent());

    $sealed = array_values(array_filter(bundleRecords($bundle, 'finding'), static fn (array $r): bool => $r['statement'] === 'Sealed'))[0];
    expect(Parsed::rows($sealed, 'citations'))->toBe([]);
    $text = json_encode($bundle);
    expect(is_string($text) && (str_contains($text, 'secret') || str_contains($text, 'EV-002') || str_contains($text, hash('sha256', 'EV-002'))))->toBeFalse();
    $s->lead->get(BUNDLES."/{$id}")->assertJsonPath('withheld_evidence', 1)->assertJsonPath('withheld_citations', 1);
});

it('is for a Lead who is a person, runs as a job and records the SHA-256 in the audit log', function (): void {
    $s = bundleScene();
    foreach ([$s->analyst, $s->viewer, $s->agent] as $other) {
        $other->post(BUNDLES)->assertForbidden();
        $other->get(BUNDLES)->assertForbidden();
    }
    $s->outsider->post(BUNDLES)->assertNotFound();

    $job = $s->lead->post(BUNDLES)->assertStatus(202)->assertJsonPath('status', 'queued');
    $id = Json::string($job, 'id');
    $s->lead->get(BUNDLES."/{$id}/download")->assertConflict();
    Queue::assertPushed(GenerateBundleExport::class, static fn (GenerateBundleExport $j): bool => $j->exportId === $id);
    app()->call([new GenerateBundleExport($id), 'handle']);
    app()->call([new GenerateBundleExport($id), 'handle']);

    $done = $s->lead->get(BUNDLES."/{$id}")->assertOk()->assertJsonPath('status', 'succeeded');
    $file = $s->lead->get(BUNDLES."/{$id}/download")->assertOk()->assertHeader('X-Export-SHA256', Json::string($done, 'sha256'));
    expect(hash('sha256', (string) $file->getContent()))->toBe($done->json('sha256'))->and($done->json('record_count'))->toBe(21);
    expect(Parsed::str(Parsed::lastAudit('bundle_exports', $id), 'sha256'))->toBe($done->json('sha256'))
        ->and(Api::rows($s->lead->get(BUNDLES)))->toHaveCount(1);
});

it('works on a closed Incident', function (): void {
    $s = bundleScene();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => 2])->assertOk();

    expect(bundleRecords(exportBundle($s->lead)))->toHaveCount(21);
});

it('exports sample-of and software links and re-imports them into a new Incident unchanged', function (): void {
    Storage::fake();
    Queue::fake();
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $cite = [['evidence' => 'EV-001', 'locator' => 'sandbox']];
    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Cobalt Strike', 'external_id' => 'S0154'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'tool', 'name' => 'PsExec', 'external_id' => 'S0029'])->assertCreated();
    $file = $s->record('file', ['name' => 'beacon.exe', 'sha256' => str_repeat('a', 64)]);
    $s->analyst->post(TimelineScene::BASE.'/reference-links', ['type' => 'sample-of', 'source' => $file, 'reference' => 'S0154', 'citations' => $cite])->assertCreated();
    TimelineScene::event($s, ['description' => 'Launched', 'time' => '2026-11-28T02:00:00Z', 'software' => ['S0029'], 'citations' => $cite]);

    $bundle = exportBundle($s->lead);
    $links = array_column(bundleRecords($bundle, 'reference_link'), null, 'link_type');
    expect(array_keys($links))->toBe(['sample-of', 'uses'])->and($links['sample-of']['reference'])->toBe('REF-MA-0001')->and($links['uses']['reference'])->toBe('REF-TL-0001');

    importTarget($s);
    $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertCreated()->assertJsonPath('batch.status', 'succeeded');
    expect(bundleRecords(exportBundle($s->lead, 'INC-0002')))->toBe(bundleRecords($bundle));
});
