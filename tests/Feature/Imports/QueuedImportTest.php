<?php

declare(strict_types=1);

use App\Imports\RunImport;
use Illuminate\Queue\MaxAttemptsExceededException;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

/** A scene whose inline limit is tiny, so any bundle is queued. */
function queuedScene(): ObservationScene
{
    Storage::fake();
    Queue::fake();
    config(['imports.inline_max_bytes' => 10]);

    return ObservationScene::make();
}

function runQueued(string $importId): void
{
    app()->call([new RunImport($importId), 'handle']);
}

it('queues a large bundle and answers 202 with a job to poll', function (): void {
    $s = queuedScene();

    $id = $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01')]), JSON_THROW_ON_ERROR))
        ->assertStatus(202)->assertJsonPath('batch.status', 'queued')->assertJsonPath('batch.code', 'IM-001')->assertJsonPath('already_imported', false)
        ->json('batch.code');

    Queue::assertPushed(RunImport::class);
    expect($id)->toBe('IM-001')->and(DB::table('observations')->count())->toBe(0);
    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertOk()->assertJsonPath('status', 'queued');
});

it('validates and applies it in the worker, then reports succeeded', function (): void {
    $s = queuedScene();
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01'), Bundles::ip('i1', '203.0.113.9')]), JSON_THROW_ON_ERROR))->assertStatus(202);
    runQueued(Bundles::firstImportId());

    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertOk()->assertJsonPath('status', 'succeeded')->assertJsonPath('created', 2)->assertJsonPath('source', 'EDR export');
    expect(DB::table('observations')->count())->toBe(2)->and(Storage::allFiles())->toBe([]);
});

it('fails a refused bundle in the worker with its problems and changes nothing', function (): void {
    $s = queuedScene();
    $bundle = Bundles::make([Bundles::host('h1', 'fs-01'), ['type' => 'verdict', 'id' => 'v1', 'observation' => 'h1', 'verdict' => 'evil', 'citations' => []]]);
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode($bundle, JSON_THROW_ON_ERROR))->assertStatus(202);
    $id = Bundles::firstImportId();

    runQueued($id);

    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertOk()->assertJsonPath('status', 'failed')->assertJsonPath('problems.0', fn (string $p): bool => str_contains($p, 'record v1'));
    expect(DB::table('observations')->count())->toBe(0)->and(Storage::allFiles())->toBe([]);

    $s->analyst->postRaw(Bundles::IMPORTS, json_encode($bundle, JSON_THROW_ON_ERROR))->assertStatus(202)->assertJsonPath('batch.code', 'IM-002');
});

it('fails with the storage cause when the worker cannot read the upload', function (): void {
    $s = queuedScene();
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01')]), JSON_THROW_ON_ERROR))->assertStatus(202);
    foreach (Storage::allFiles() as $file) {
        Storage::delete($file);
    }

    runQueued(Bundles::firstImportId());

    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertJsonPath('status', 'failed')
        ->assertJsonPath('problems.0', fn (string $p): bool => str_contains($p, 'FILESYSTEM_DISK'));
});

it('runs a job twice without applying twice', function (): void {
    $s = queuedScene();
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01')]), JSON_THROW_ON_ERROR))->assertStatus(202);
    $id = Bundles::firstImportId();

    runQueued($id);
    runQueued($id);

    expect(DB::table('observations')->count())->toBe(1)->and(DB::table('import_records')->count())->toBe(1);
});

it('answers the same queued bytes with the Import already waiting', function (): void {
    $s = queuedScene();
    $raw = json_encode(Bundles::make([Bundles::host('h1', 'fs-01')]), JSON_THROW_ON_ERROR);
    $s->analyst->postRaw(Bundles::IMPORTS, $raw)->assertStatus(202);

    $s->analyst->postRaw(Bundles::IMPORTS, $raw)->assertOk()->assertJsonPath('already_imported', true)->assertJsonPath('batch.code', 'IM-001')->assertJsonPath('batch.status', 'queued');

    expect(DB::table('imports')->count())->toBe(1);
});

it('refuses a bundle over the size limit', function (): void {
    $s = queuedScene();
    config(['imports.max_bytes' => 50]);

    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01')]), JSON_THROW_ON_ERROR))->assertStatus(413);
});

/** Every record's nested savepoints hold a lock until commit, so a big bundle needs a roomy lock table. */
function maxLocksPerTransaction(): int
{
    $value = DB::scalar("select current_setting('max_locks_per_transaction')");

    return is_numeric($value) ? (int) $value : 0;
}

it('runs on the imports queue, once, and never overlaps itself', function (): void {
    $job = new RunImport('abc');

    expect($job->queue)->toBe('imports')->and($job->tries)->toBe(1)
        ->and(config('queue.connections.redis.retry_after'))->toBeGreaterThan($job->timeout)
        ->and(config('horizon.defaults.supervisor-imports.timeout'))->toBeGreaterThanOrEqual($job->timeout);
    $middleware = $job->middleware()[0];
    assert($middleware instanceof WithoutOverlapping);
    expect($middleware->releaseAfter)->toBeNull();
});

it('records the real cause when the job times out or its worker dies', function (): void {
    $s = queuedScene();
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([Bundles::host('h1', 'fs-01')]), JSON_THROW_ON_ERROR))->assertStatus(202);
    $id = Bundles::firstImportId();

    (new RunImport($id))->failed(new TimeoutExceededException);
    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertJsonPath('status', 'failed')->assertJsonPath('problems.0', fn (string $p): bool => str_contains($p, 'longer than 3600 seconds'));

    expect(RunImport::reason(new MaxAttemptsExceededException, 3600))->toContain('out of memory')
        ->and(RunImport::reason(new RuntimeException('boom'), 3600))->toBe('The import failed: boom');
});

it('imports a 5,000 record bundle in one Import', function (): void {
    $s = queuedScene();
    $records = [];
    for ($i = 0; $i < 5000; $i++) {
        $records[] = Bundles::host("h{$i}", "fs-{$i}");
    }
    $s->analyst->postRaw(Bundles::IMPORTS, json_encode(Bundles::make($records), JSON_THROW_ON_ERROR))->assertStatus(202);

    runQueued(Bundles::firstImportId());

    $s->viewer->get(Bundles::IMPORTS.'/IM-001')->assertJsonPath('status', 'succeeded')->assertJsonPath('created', 5000);
})->skip(fn (): bool => maxLocksPerTransaction() < 4096, 'needs max_locks_per_transaction >= 4096 (compose postgres sets it; shared test services may not)');
