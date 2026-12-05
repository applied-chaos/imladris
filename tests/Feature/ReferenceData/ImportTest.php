<?php

declare(strict_types=1);

use App\ReferenceData\ImportReferenceBundle;
use App\ReferenceData\ReferenceItem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Api;
use Tests\Support\ReferenceScene;
use Tests\Support\StixBundles;

/**
 * Uploads a bundle and returns the import id; the job is queued, not run.
 *
 * @param  array<string, mixed>  $bundle
 */
function queueImport(Api $who, array $bundle, string $name = 'bundle.json'): string
{
    $id = $who->upload('/api/reference-data/imports', [], ['file' => StixBundles::upload($bundle, $name)])
        ->assertStatus(202)->assertJsonPath('status', 'queued')->assertJsonPath('source', $name)->json('id');
    assert(is_string($id));

    return $id;
}

function runJob(string $id): void
{
    app()->call([new ImportReferenceBundle($id), 'handle']);
}

beforeEach(function (): void {
    Storage::fake();
    Queue::fake();
});

it('accepts a bundle from a Lead or Admin as a queued job and loads nothing until it runs', function (): void {
    $s = ReferenceScene::make();

    $id = queueImport($s->lead, StixBundles::attack());
    queueImport($s->admin, StixBundles::attack());

    Queue::assertPushed(ImportReferenceBundle::class, 2);
    expect(DB::table('reference_items')->count())->toBe(0);
    $s->lead->get("/api/reference-data/imports/{$id}")->assertOk()->assertJsonPath('status', 'queued')->assertJsonPath('counts', null);
});

it('refuses uploads from everyone else and requires a file', function (): void {
    $s = ReferenceScene::make();
    foreach ([$s->analyst, $s->viewer, $s->outsider] as $who) {
        $who->upload('/api/reference-data/imports', [], ['file' => StixBundles::upload(StixBundles::attack())])->assertForbidden();
    }
    $s->lead->post('/api/reference-data/imports')->assertUnprocessable()->assertJsonValidationErrors('file');
    Queue::assertNotPushed(ImportReferenceBundle::class);
});

it('loads objects keeping each stix_id, with relations and counts', function (): void {
    $s = ReferenceScene::make();
    $id = queueImport($s->lead, StixBundles::attack(), 'enterprise-attack.json');

    runJob($id);

    $s->lead->get("/api/reference-data/imports/{$id}")->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonPath('skipped', 2);
    expect($s->lead->get("/api/reference-data/imports/{$id}")->json('counts'))
        ->toEqual(['threat_actor' => 1, 'intrusion_set' => 1, 'attack_pattern' => 2, 'vulnerability' => 1, 'malware' => 0, 'tool' => 0, 'relations' => 2]);
    expect(ReferenceItem::query()->orderBy('code')->pluck('stix_id', 'code')->all())->toBe([
        'REF-AP-0001' => 'attack-pattern--1', 'REF-AP-0002' => 'attack-pattern--2', 'REF-IS-01' => 'intrusion-set--1',
        'REF-TA-01' => 'threat-actor--1', 'REF-VU-0001' => 'vulnerability--1',
    ]);
    expect(DB::table('reference_relations')->orderBy('stix_id')->pluck('stix_id')->all())->toBe(['relationship--1', 'relationship--2']);
    $s->viewer->get('/api/reference-data/T1110.003')->assertJsonPath('name', 'Password Spraying')->assertJsonPath('attributes.tactics.0', 'credential-access')
        ->assertJsonPath('attributes.platforms.1', 'Linux')->assertJsonPath('used_by.0.name', 'Grey Heron');
    $s->viewer->get('/api/reference-data/REF-IS-01')->assertJsonPath('external_id', 'G9001')->assertJsonPath('attributes.aliases', ['HERON-7'])->assertJsonPath('attributes.motivation', 'Financial');
    $s->viewer->get('/api/reference-data/REF-TA-01')->assertJsonPath('attributed_to.0.name', 'Grey Heron');
    $s->viewer->get('/api/reference-data')->assertJsonPath('last_sync.source', 'enterprise-attack.json')->assertJsonPath('last_sync.counts.relations', 2);
    Storage::assertDirectoryEmpty('reference-imports');
});

it('is idempotent: a second load of the same bundle, or a rerun of the same job, changes nothing', function (): void {
    $s = ReferenceScene::make();
    runJob(queueImport($s->lead, StixBundles::attack()));
    $audit = DB::table('audit_log')->count();

    $again = queueImport($s->admin, StixBundles::attack());
    runJob($again);
    expect($s->admin->get("/api/reference-data/imports/{$again}")->json('counts'))
        ->toEqual(['threat_actor' => 0, 'intrusion_set' => 0, 'attack_pattern' => 0, 'vulnerability' => 0, 'malware' => 0, 'tool' => 0, 'relations' => 0]);
    runJob($again);

    expect(DB::table('reference_items')->count())->toBe(5)->and(DB::table('reference_relations')->count())->toBe(2)
        ->and(ReferenceItem::query()->max('version'))->toBe(1);
    // Only the second import's own row changed (queued to running to succeeded).
    expect(DB::table('audit_log')->count() - $audit)->toBe(3);
});

it('updates items it already holds by stix_id, keeping their codes', function (): void {
    $s = ReferenceScene::make();
    runJob(queueImport($s->lead, StixBundles::attack()));
    $objects = StixBundles::objects();
    $objects[0] = [...$objects[0], 'name' => 'Password Spraying (renamed)', 'x_mitre_platforms' => ['Windows']];
    $changed = ['type' => 'bundle', 'objects' => $objects];

    $id = queueImport($s->lead, $changed);
    runJob($id);

    $s->lead->get("/api/reference-data/imports/{$id}")->assertJsonPath('counts.attack_pattern', 1);
    $s->viewer->get('/api/reference-data/REF-AP-0001')->assertJsonPath('name', 'Password Spraying (renamed)')->assertJsonPath('version', 2)->assertJsonPath('attributes.platforms', ['Windows']);
});

it('adopts an item added by hand and keeps its description when the bundle has none', function (): void {
    $s = ReferenceScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'unknown crew', 'description' => 'Ours'])->assertCreated();

    runJob(queueImport($s->lead, StixBundles::attack()));

    $s->viewer->get('/api/reference-data/REF-TA-01')->assertJsonPath('description', 'Ours')->assertJsonPath('attributes.threat_actor_types.0', 'crime-syndicate');
    expect(ReferenceItem::query()->where('code', 'REF-TA-01')->value('stix_id'))->toBe('threat-actor--1')->and(ReferenceItem::query()->where('kind', 'threat_actor')->count())->toBe(1);
});

it('resolves relationship ends loaded by an earlier bundle', function (): void {
    $s = ReferenceScene::make();
    $objects = StixBundles::objects();
    runJob(queueImport($s->lead, ['type' => 'bundle', 'objects' => array_slice($objects, 0, 7)]));
    expect(DB::table('reference_relations')->count())->toBe(0);

    runJob(queueImport($s->lead, ['type' => 'bundle', 'objects' => array_slice($objects, 7)]));

    expect(DB::table('reference_relations')->count())->toBe(2);
});

it('fails a bundle that is not STIX and keeps everything else, without retrying', function (): void {
    $s = ReferenceScene::make();
    $id = queueImport($s->lead, ['type' => 'not-a-bundle']);
    runJob($id);
    $s->lead->get("/api/reference-data/imports/{$id}")->assertJsonPath('status', 'failed')->assertJsonPath('error', 'Not a STIX 2.1 bundle (expected type: bundle)')->assertJsonPath('counts', null);

    $text = $s->lead->upload('/api/reference-data/imports', [], ['file' => UploadedFile::fake()->createWithContent('x.json', '{broken')])->json('id');
    assert(is_string($text));
    runJob($text);
    $s->lead->get("/api/reference-data/imports/{$text}")->assertJsonPath('status', 'failed');
    expect(DB::table('reference_items')->count())->toBe(0);
    Storage::assertDirectoryEmpty('reference-imports');
});

it('fails with the storage cause when the worker cannot read the upload', function (): void {
    $s = ReferenceScene::make();
    $id = queueImport($s->lead, StixBundles::attack());
    Storage::deleteDirectory('reference-imports');

    runJob($id);

    $s->lead->get("/api/reference-data/imports/{$id}")->assertJsonPath('status', 'failed')
        ->assertJsonPath('error', fn (string $error): bool => str_contains($error, 'FILESYSTEM_DISK'));
});

it('marks the import failed when the job gives up', function (): void {
    $s = ReferenceScene::make();
    $id = queueImport($s->lead, StixBundles::attack());

    (new ImportReferenceBundle($id))->failed(new RuntimeException('boom'));

    $s->lead->get("/api/reference-data/imports/{$id}")->assertJsonPath('status', 'failed')->assertJsonPath('error', 'The import stopped unexpectedly; try again');
});

it('shows an import to Leads and Admins only', function (): void {
    $s = ReferenceScene::make();
    $id = queueImport($s->lead, StixBundles::attack());

    $s->admin->get("/api/reference-data/imports/{$id}")->assertOk();
    $s->analyst->get("/api/reference-data/imports/{$id}")->assertForbidden();
    $s->lead->get('/api/reference-data/imports/'.fake()->uuid())->assertNotFound();
});
