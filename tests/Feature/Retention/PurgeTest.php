<?php

declare(strict_types=1);

use App\Evidence\Custody;
use App\Evidence\CustodyAction;
use App\Evidence\Evidence;
use App\Incidents\Incident;
use App\Jobs\PurgeIncident;
use App\Models\Principal;
use App\Retention\IncidentTombstone;
use App\Retention\RetentionPeriod;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\Api;
use Tests\Support\Bundles;
use Tests\Support\IndicatorScene;
use Tests\Support\ObservationScene;
use Tests\Support\Parsed;
use Tests\Support\TimelineScene;

const ADMIN_PURGE = '/api/admin/retention/incidents/INC-0001/purge';

/** INC-0001 with one of most things and stored bytes, INC-0002 beside it; INC-0001 is closed and expired. */
function purgeScene(): ObservationScene
{
    config(['evidence.disk' => 'evidence']);
    Storage::fake('evidence');
    Queue::fake();
    $s = ObservationScene::make();
    $analyst = Principal::query()->where('username', 'analyst')->firstOrFail();
    foreach (['EV-001', 'EV-002'] as $code) {
        $evidence = ObservationScene::evidence($code);
        Storage::disk('evidence')->put($evidence->storage_key, "bytes of {$code}");
        Custody::record($evidence, $analyst, CustodyAction::Collected, 'Collected', true);
    }
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->record('host', ['name' => 'dc-01']);
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4']];
    $s->analyst->post(TimelineScene::BASE.'/relationships', ['type' => 'related-to', 'source' => 'HO-001', 'target' => 'HO-002', 'citations' => $cite])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/findings', ['statement' => 'Backup account used', 'narrative' => 'n', 'confidence' => 80, 'citations' => [['target' => 'EV-001']]])->assertCreated();
    TimelineScene::event($s, ['observations' => [$host], 'citations' => $cite]);
    IndicatorScene::indicator($s, ['citations' => $cite, 'links' => [['relation' => 'based-on', 'code' => 'HO-001']]]);
    $s->analyst->post(TimelineScene::BASE.'/observations/HO-001/tags', ['name' => 'key'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/observations/HO-001/tags', ['name' => 'needs-legal'])->assertOk();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h9', 'imported-01')]))->assertCreated();
    $s->lead->post(TimelineScene::BASE.'/imports/IM-001/rollback', ['confirm' => 'IM-001', 'with_dependents' => true])->assertOk();

    $s->lead->post('/api/incidents', ['title' => 'Other'])->assertCreated();
    $s->lead->post('/api/incidents/INC-0002/observations', ['kind' => 'host', 'name' => 'other-01'])->assertCreated();

    $version = $s->lead->get(TimelineScene::BASE)->json('version');
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => $version])->assertOk();
    expirePeriod();

    return $s;
}

function expirePeriod(): void
{
    RetentionPeriod::query()->update(['expires_at' => Date::now()->subDay()]);
}

function adminApi(): Api
{
    return Api::as(Principal::query()->where('username', 'root')->first() ?? Principal::factory()->admin()->create(['username' => 'root']));
}

function runPurge(string $code = 'INC-0001'): void
{
    $admin = Principal::query()->where('username', 'root')->firstOrFail();
    app()->call([new PurgeIncident($code, $admin->id), 'handle']);
}

/** @return list<string> */
function storageKeys(): array
{
    return array_values(Evidence::query()->orderBy('code')->get()->map(static fn (Evidence $e): string => $e->storage_key)->all());
}

function rowsFor(string $table, string $incidentId): int
{
    return DB::table($table)->where('incident_id', $incidentId)->count();
}

it('purges an expired closed Incident: rows, audit, custody and stored bytes go; a tombstone with the hash manifest stays', function (): void {
    $s = purgeScene();
    $incidentId = Incident::query()->where('code', 'INC-0001')->firstOrFail()->id;
    $otherId = Incident::query()->where('code', 'INC-0002')->firstOrFail()->id;
    $otherAudit = rowsFor('audit_log', $otherId);
    $keys = storageKeys();
    Storage::disk('evidence')->assertExists($keys[0]);

    adminApi()->get(ADMIN_PURGE)->assertOk()->assertJsonPath('eligible', true)->assertJsonPath('evidence_items', 2)->assertJsonPath('manifest_hashes', 2);
    adminApi()->post(ADMIN_PURGE, ['confirm' => 'INC-0001'])->assertStatus(202)->assertJsonPath('code', 'INC-0001');
    Queue::assertPushed(PurgeIncident::class);
    expect(DB::table('incidents')->where('code', 'INC-0001')->exists())->toBeTrue();

    runPurge();

    foreach (['observations', 'relationships', 'findings', 'events', 'indicators', 'indicator_links', 'tag_uses', 'tags', 'citations', 'audit_log', 'evidence', 'incident_members', 'retention_periods', 'agent_tokens', 'imports', 'import_rollbacks'] as $table) {
        expect(rowsFor($table, $incidentId))->toBe(0, $table);
    }
    expect(DB::table('incidents')->where('code', 'INC-0001')->exists())->toBeFalse()
        ->and(DB::table('tags')->pluck('name')->all())->toBe(['key'])
        ->and(DB::table('custody_entries')->count())->toBe(0)
        ->and(rowsFor('audit_log', $otherId))->toBe($otherAudit)
        ->and(DB::table('observations')->where('incident_id', $otherId)->count())->toBe(1);
    foreach ($keys as $key) {
        Storage::disk('evidence')->assertMissing($key);
    }

    $tombstone = Parsed::decode((string) adminApi()->get('/api/admin/retention/tombstones/INC-0001')->assertOk()->getContent());
    expect($tombstone)->toMatchArray(['code' => 'INC-0001', 'title' => 'Finance intrusion', 'purged_by' => 'root', 'retention_set_by' => 'lead', 'bytes_removed' => true])
        ->and(array_column(Parsed::rows($tombstone, 'manifest'), 'sha256'))->toBe([hash('sha256', 'EV-001'), hash('sha256', 'EV-002')])
        ->and(Parsed::str($tombstone, 'manifest_sha256'))->toMatch('/^[0-9a-f]{64}$/');
    adminApi()->get('/api/admin/retention')->assertJsonPath('closed.0.purge', 'purged')->assertJsonPath('tombstones.0.code', 'INC-0001');
    expect(DB::table('audit_log')->where('entity_type', 'incident_tombstones')->whereNull('incident_id')->count())->toBe(1);
    $s->lead->get(TimelineScene::BASE)->assertNotFound();
});

it('refuses a Purge that is not by an Admin, mistyped, premature, or of something not closed', function (): void {
    $s = purgeScene();
    adminApi();

    $s->lead->post(ADMIN_PURGE, ['confirm' => 'INC-0001'])->assertForbidden();
    $s->lead->get(ADMIN_PURGE)->assertForbidden();
    adminApi()->post(ADMIN_PURGE, ['confirm' => 'INC-0009'])->assertUnprocessable();
    adminApi()->post(ADMIN_PURGE, [])->assertUnprocessable();
    adminApi()->post('/api/admin/retention/incidents/INC-0002/purge', ['confirm' => 'INC-0002'])->assertNotFound();
    adminApi()->post('/api/admin/retention/incidents/INC-0077/purge', ['confirm' => 'INC-0077'])->assertNotFound();

    RetentionPeriod::query()->update(['expires_at' => Date::now()->addDay()]);
    adminApi()->post(ADMIN_PURGE, ['confirm' => 'INC-0001'])->assertConflict();
    adminApi()->get(ADMIN_PURGE)->assertOk()->assertJsonPath('eligible', false);

    Queue::assertNotPushed(PurgeIncident::class);
    expect(DB::table('incidents')->where('code', 'INC-0001')->exists())->toBeTrue();
});

it('does nothing when the job runs for an Incident that is no longer eligible', function (): void {
    purgeScene();
    adminApi();
    RetentionPeriod::query()->update(['expires_at' => Date::now()->addDay()]);

    expect(fn () => runPurge())->toThrow(HttpException::class);
    expect(DB::table('incidents')->where('code', 'INC-0001')->exists())->toBeTrue()
        ->and(IncidentTombstone::query()->count())->toBe(0);
});

it('finishes after a crash while removing bytes and is harmless to repeat', function (): void {
    purgeScene();
    adminApi();
    $keys = storageKeys();
    $stuck = Storage::disk('evidence')->path($keys[1]);
    unlink($stuck);
    mkdir($stuck);
    file_put_contents("{$stuck}/blocker", 'x');

    expect(fn () => runPurge())->toThrow(RuntimeException::class);
    $tombstone = IncidentTombstone::query()->firstOrFail();
    expect($tombstone->blobs_removed_at)->toBeNull()
        ->and(DB::table('incidents')->where('code', 'INC-0001')->exists())->toBeFalse();

    unlink("{$stuck}/blocker");
    rmdir($stuck);
    runPurge();
    runPurge();

    expect(IncidentTombstone::query()->count())->toBe(1)
        ->and($tombstone->fresh()?->blobs_removed_at)->not->toBeNull();
    foreach ($keys as $key) {
        Storage::disk('evidence')->assertMissing($key);
    }
});

it('repeating the request for a purged Incident is accepted and changes nothing', function (): void {
    purgeScene();
    adminApi();
    runPurge();

    adminApi()->post(ADMIN_PURGE, ['confirm' => 'INC-0001'])->assertStatus(202);
    adminApi()->get('/api/admin/retention/tombstones/INC-0077')->assertNotFound();
    expect(IncidentTombstone::query()->count())->toBe(1);
});
