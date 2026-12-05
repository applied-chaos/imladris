<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Nvd\NvdMirror;
use App\Nvd\NvdMirrorEntry;
use App\Nvd\NvdMirrorRun;
use App\Nvd\NvdMirrorRunner;
use App\Nvd\NvdRefresh;
use App\Nvd\NvdVulnerabilities;
use App\Nvd\RunNvdMirror;
use App\ReferenceData\ImportStatus;
use App\ReferenceData\ReferenceItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\NvdFiles;
use Tests\Support\ReferenceScene;

beforeEach(function (): void {
    Storage::fake();
    Http::preventStrayRequests();
    NvdFiles::year();
});

afterEach(fn () => NvdFiles::cleanup());

it('refreshes imported items whose Mirror row is newer, leaves KEV-only ones, and withdraws Rejected ones', function (): void {
    $admin = Principal::factory()->admin()->create(['username' => 'root']);
    $nvd = app(NvdVulnerabilities::class);
    $mirror = app(NvdMirror::class);
    $old = NvdFiles::cve('CVE-2024-00001', '2024-01-01T00:00:00.000');
    $mirror->store([
        NvdFiles::mirror($old),
        NvdFiles::mirror(NvdFiles::cve('CVE-2024-00002', '2024-01-01T00:00:00.000')),
        NvdFiles::mirror(NvdFiles::cve('CVE-2024-00003', '2024-01-01T00:00:00.000')),
    ]);
    $nvd->ensure(['CVE-2024-00001', 'CVE-2024-00002'], $admin);
    $kevOnly = ReferenceItem::query()->forceCreate([
        'kind' => 'vulnerability', 'code' => 'REF-VU-0099', 'natural_key' => 'CVE-2024-00003', 'external_id' => 'CVE-2024-00003',
        'name' => 'CVE-2024-00003', 'details' => ['products' => ['Acme']], 'author_id' => $admin->id,
    ]);
    $untouched = ReferenceItem::query()->where('external_id', 'CVE-2024-00001')->sole()->version;

    $newer = json_encode(['vulnerabilities' => [
        ['cve' => NvdFiles::cve('CVE-2024-00001', '2024-05-01T00:00:00.000', ['descriptions' => [['lang' => 'en', 'value' => 'Rewritten']]])],
        ['cve' => NvdFiles::cve('CVE-2024-00002', '2024-05-01T00:00:00.000', ['vulnStatus' => 'Rejected'])],
        ['cve' => NvdFiles::cve('CVE-2024-00003', '2024-05-01T00:00:00.000')],
    ]], JSON_THROW_ON_ERROR);

    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly($newer), '--only' => 'modified', '--as' => 'root'])
        ->expectsOutputToContain('Updated 1 imported items; withdrew 1')->assertSuccessful();

    $one = ReferenceItem::query()->where('external_id', 'CVE-2024-00001')->sole();
    expect($one->version)->toBe($untouched + 1)
        ->and($one->description)->toBe('Rewritten')
        ->and($one->details['description'])->toBe('Rewritten')
        ->and($one->details['last_modified'])->toBe('2024-05-01T00:00:00.000Z')
        ->and(ReferenceItem::query()->where('external_id', 'CVE-2024-00002')->exists())->toBeFalse()
        ->and($kevOnly->refresh()->version)->toBe(1)
        ->and($kevOnly->details)->toBe(['products' => ['Acme']]);

    // A rerun with nothing newer changes nothing.
    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly($newer), '--only' => 'modified', '--force' => true, '--as' => 'root'])->assertSuccessful();
    expect(ReferenceItem::query()->where('external_id', 'CVE-2024-00001')->sole()->version)->toBe($one->version);
});

it('reports the Mirror state', function (): void {
    $s = ReferenceScene::make();
    $s->viewer->get('/api/reference-data/nvd/status')->assertOk()->assertExactJson(['cve_count' => 0, 'feeds' => [], 'last_run' => null, 'items_created' => 0, 'items_updated' => 0]);

    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly(), '--only' => 'modified'])->assertSuccessful();
    app(NvdVulnerabilities::class)->ensure(['CVE-2020-0796'], Principal::query()->where('username', 'root')->firstOrFail());

    $s->viewer->get('/api/reference-data/nvd/status')->assertOk()
        ->assertJsonPath('cve_count', 3)
        ->assertJsonPath('feeds.0.name', 'nvdcve-2.0-modified')
        ->assertJsonPath('feeds.0.cve_count', 3)
        ->assertJsonPath('feeds.0.sha256', hash('sha256', NvdFiles::fixture()))
        ->assertJsonPath('last_run.status', 'succeeded')
        ->assertJsonPath('items_created', 1);
    $s->outsider->get('/api/reference-data/nvd/status')->assertOk();
});

it('queues a refresh for a Lead or Admin and returns the run in flight', function (): void {
    Queue::fake();
    $s = ReferenceScene::make();

    $s->analyst->post('/api/reference-data/nvd/refresh')->assertForbidden();
    $first = $s->lead->post('/api/reference-data/nvd/refresh')->assertStatus(202)->assertJsonPath('status', 'queued')->assertJsonPath('started_at', null)->json('id');
    $s->admin->post('/api/reference-data/nvd/refresh')->assertStatus(202)->assertJsonPath('id', $first);

    Queue::assertPushed(RunNvdMirror::class, 1);
    $s->viewer->get('/api/reference-data/nvd/status')->assertJsonPath('last_run.id', $first);
    expect(NvdMirrorRun::query()->sole()->status)->toBe(ImportStatus::Queued);
});

it('runs the queued refresh through the same code as the command', function (): void {
    $dir = NvdFiles::modifiedOnly();
    $run = NvdMirrorRun::query()->create(['status' => ImportStatus::Queued]);
    Http::fake([
        '*.meta' => fn () => Http::response((string) file_get_contents($dir.'/nvdcve-2.0-modified.meta')),
        '*.json.gz' => fn () => Http::response((string) file_get_contents($dir.'/nvdcve-2.0-modified.json.gz')),
    ]);

    (new RunNvdMirror($run->id))->handle(app(NvdMirrorRunner::class));
    (new RunNvdMirror($run->id))->handle(app(NvdMirrorRunner::class));

    $run->refresh();
    expect($run->status)->toBe(ImportStatus::Succeeded)->and($run->started_at)->not->toBeNull()->and($run->finished_at)->not->toBeNull()
        ->and(array_keys($run->progress))->toHaveCount(2)
        ->and(NvdMirrorEntry::query()->count())->toBe(3);
});

it('imports CVEs ahead of need for a Lead or Admin and names the one it refuses', function (): void {
    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly(), '--only' => 'modified'])->assertSuccessful();
    $s = ReferenceScene::make();

    $s->analyst->post('/api/reference-data/nvd/imports', ['cves' => ['CVE-2020-0796']])->assertForbidden();
    $s->lead->post('/api/reference-data/nvd/imports', ['cves' => ['CVE-2020-0796', 'cve-2021-41773']])->assertOk()
        ->assertJsonPath('items.0.external_id', 'CVE-2020-0796')
        ->assertJsonPath('items.1.attributes.cvss_score', 7.5);
    $s->lead->post('/api/reference-data/nvd/imports', ['cves' => ['CVE-2020-0796', 'CVE-2019-0001']])->assertUnprocessable()
        ->assertJsonPath('errors', ['cves.1' => ['CVE-2019-0001 is Rejected in NVD.']]);
    $s->lead->post('/api/reference-data/nvd/imports', ['cves' => []])->assertUnprocessable();
    expect(ReferenceItem::query()->count())->toBe(2);
});

it('filters Vulnerabilities by CVSS range, KEV membership and status', function (): void {
    $s = ReferenceScene::make();
    $root = Principal::query()->where('username', 'root')->firstOrFail();
    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly(), '--only' => 'modified'])->assertSuccessful();
    app(NvdVulnerabilities::class)->ensure(['CVE-2020-0796', 'CVE-2021-41773'], $root);
    NvdFiles::artisan('reference-data:import', ['source' => 'kev', '--file' => __DIR__.'/../../Fixtures/reference/kev-sample.json', '--as' => 'root'])->assertSuccessful();
    $codes = static fn (string $query): array => array_map(
        static fn (mixed $i): string => is_array($i) && is_string($i['external_id'] ?? null) ? $i['external_id'] : '',
        (array) $s->viewer->get("/api/reference-data?kind=vulnerability&{$query}")->assertOk()->json('items'),
    );

    expect($codes('cvss_min=9'))->toBe(['CVE-2020-0796'])
        ->and($codes('cvss_max=8'))->toBe(['CVE-2021-41773'])
        ->and($codes('cvss_min=7&cvss_max=10'))->toBe(['CVE-2020-0796', 'CVE-2021-41773'])
        ->and($codes('kev=true'))->toBe(['CVE-2024-10441', 'CVE-2026-139934'])
        ->and($codes('kev=false'))->toBe(['CVE-2020-0796', 'CVE-2021-41773'])
        ->and($codes('vuln_status=analyzed'))->toBe(['CVE-2020-0796', 'CVE-2021-41773'])
        ->and($codes('vuln_status=Rejected'))->toBe([]);
    $s->viewer->get('/api/reference-data?kind=vulnerability&cvss_min=11')->assertUnprocessable();
});

it('skips an item edited during the refresh and finishes the run', function (): void {
    $admin = Principal::factory()->admin()->create(['username' => 'root']);
    app(NvdMirror::class)->store([NvdFiles::mirror(NvdFiles::cve('CVE-2024-00001', '2024-01-01T00:00:00.000'))]);
    app(NvdVulnerabilities::class)->ensure(['CVE-2024-00001'], $admin);
    app(NvdMirror::class)->store([NvdFiles::mirror(NvdFiles::cve('CVE-2024-00001', '2024-05-01T00:00:00.000'))]);
    $bumped = false;
    ReferenceItem::retrieved(static function (ReferenceItem $item) use (&$bumped): void {
        // Simulates a concurrent edit landing between the read and the locked write.
        if (! $bumped) {
            $bumped = true;
            ReferenceItem::query()->whereKey($item->id)->increment('version');
        }
    });

    $run = NvdMirrorRun::query()->create(['status' => ImportStatus::Running]);
    $result = app(NvdRefresh::class)->run($run, $admin);
    ReferenceItem::flushEventListeners();

    expect($result['updated'])->toBe(0);
});
