<?php

declare(strict_types=1);

use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Findings\Finding;
use App\Incidents\Incident;
use App\Jobs\GenerateBundleExport;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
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
    $s->analyst->post(TimelineScene::BASE.'/review/FD-004/reject', ['reason' => 'wrong'])->assertOk();
    Finding::query()->where('code', 'FD-001')->update(['tlp' => 'RED']);
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'contained', 'version' => 1])->assertOk();

    return $s;
}

/** @return array<string, mixed> the downloaded bundle */
function exportBundle(Api $as, string $incident = 'INC-0001'): array
{
    $id = Json::string($as->post("/api/incidents/{$incident}/bundle-exports")->assertStatus(202), 'id');
    app()->call([new GenerateBundleExport($id), 'handle']);
    $body = (string) $as->get("/api/incidents/{$incident}/bundle-exports/{$id}/download")->assertOk()->getContent();
    $bundle = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
    assert(is_array($bundle));

    /** @var array<string, mixed> $bundle */
    return $bundle;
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

    $types = array_count_values(array_column($bundle['records'], 'type'));
    expect($bundle['bundle_version'])->toBe('2.0')->and($types)->toBe(['observation' => 5, 'clock_skew' => 1, 'event' => 2, 'relationship' => 1, 'verdict' => 1, 'reference_link' => 2, 'finding' => 4]);
    expect(json_encode($bundle))->not->toContain('incident_status')->not->toContain('contained');

    importTarget($s);
    $imported = $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertCreated();
    expect(Json::string($imported, 'batch.status'))->toBe('succeeded')->and($imported->json('batch.created'))->toBe(count($bundle['records']));

    $again = exportBundle($s->lead, 'INC-0002');
    expect($again['records'])->toBe($bundle['records']);
    $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertOk()->assertJsonPath('already_imported', true);
});

it('keeps Review States and markings, and never loosens one', function (): void {
    $s = bundleScene();
    $bundle = exportBundle($s->lead);
    $by = static fn (string $type): array => array_values(array_filter($bundle['records'], static fn (array $r): bool => $r['type'] === $type));

    $findings = array_column($by('finding'), null, 'statement');
    expect($findings['Backup account used']['tlp'])->toBe('RED')->and($findings['Chain']['tlp'])->toBe('AMBER')->and($findings['Chain']['pap'])->toBe('AMBER')
        ->and($findings['Doubtful']['review_state'])->toBe('rejected')->and($findings['Chain']['review_state'])->toBe('accepted');
    $ip = array_values(array_filter($by('observation'), static fn (array $r): bool => $r['data']['kind'] === 'ip_address'))[0];
    $beacon = array_column($by('event'), null, 'description')['Beacon'];
    expect($ip['review_state'])->toBe('proposed')->and($beacon['review_state'])->toBe('proposed');

    importTarget($s);
    $s->lead->postRaw('/api/incidents/INC-0002/imports', json_encode($bundle, JSON_THROW_ON_ERROR))->assertCreated();
    expect(Finding::query()->where('statement', 'Backup account used')->orderByDesc('code')->firstOrFail()->tlp?->value)->toBe('RED');
});

it('cites Restricted Evidence by code and hash only', function (): void {
    $s = bundleScene();
    $bundle = exportBundle($s->lead);

    $sealed = array_values(array_filter($bundle['records'], static fn (array $r): bool => ($r['statement'] ?? '') === 'Sealed'))[0];
    expect($sealed['citations'][0])->toMatchArray(['target' => 'EV-002', 'sha256' => hash('sha256', 'EV-002'), 'locator' => '', 'excerpt' => '']);
    expect(json_encode($bundle))->not->toContain('secret');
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
    expect(hash('sha256', (string) $file->getContent()))->toBe($done->json('sha256'))->and($done->json('record_count'))->toBe(16);
    $audited = DB::table('audit_log')->where('entity_type', 'bundle_exports')->where('entity_id', $id)->orderByDesc('sequence')->first();
    expect(json_decode((string) ($audited->after ?? ''), true)['sha256'] ?? null)->toBe($done->json('sha256'))
        ->and(Api::rows($s->lead->get(BUNDLES)))->toHaveCount(1);
});

it('works on a closed Incident', function (): void {
    $s = bundleScene();
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => 2])->assertOk();

    expect(exportBundle($s->lead)['records'])->toHaveCount(16);
});
