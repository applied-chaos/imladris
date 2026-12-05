<?php

declare(strict_types=1);

use App\Nvd\NvdFeed;
use App\Nvd\NvdFeeds;
use App\Nvd\NvdMirror;
use App\Nvd\NvdMirrorEntry;
use App\Nvd\NvdMirrorRun;
use App\ReferenceData\ImportStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\Support\NvdFiles;

beforeEach(function (): void {
    Storage::fake();
    Http::preventStrayRequests();
    NvdFiles::year();
});

afterEach(fn () => NvdFiles::cleanup());

it('loads a feed into the Mirror keeping only the fields Reference Data takes', function (): void {
    $dir = NvdFiles::modifiedOnly();

    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified'])->assertSuccessful();

    expect(NvdMirrorEntry::query()->count())->toBe(3);
    $entry = NvdMirrorEntry::query()->findOrFail('CVE-2021-41773');
    expect($entry->vuln_status)->toBe('Analyzed')
        ->and($entry->data)->toEqual([
            'description' => 'A flaw was found in a change made to path normalization in Apache HTTP Server 2.4.49.',
            'cvss_score' => 7.5,
            'cvss_vector' => 'CVSS:3.1/AV:N/AC:L/PR:N/UI:N/S:U/C:H/I:N/A:N',
            'cvss_version' => '3.1',
            'cwe' => ['CWE-22'],
            'cpes' => ['cpe:2.3:a:apache:http_server:2.4.49:*:*:*:*:*:*:*', 'cpe:2.3:a:apache:http_server:2.4.50:*:*:*:*:*:*:*'],
            'published' => '2021-10-05T09:15:00.000Z',
            'last_modified' => '2024-03-01T10:00:00.000Z',
            'vuln_status' => 'Analyzed',
        ]);
    $feed = NvdFeed::query()->findOrFail(NvdFeeds::MODIFIED);
    expect($feed->cve_count)->toBe(3)->and($feed->sha256)->toBe(hash('sha256', NvdFiles::fixture()));
    $run = NvdMirrorRun::query()->sole();
    expect($run->status)->toBe(ImportStatus::Succeeded)->and($run->progress[NvdFeeds::MODIFIED])->toEqual(['state' => 'loaded', 'cves' => 3]);
});

it('skips a feed whose .meta SHA-256 is unchanged', function (): void {
    $dir = NvdFiles::modifiedOnly();
    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified'])->assertSuccessful();
    NvdMirrorEntry::query()->where('cve_id', 'CVE-2020-0796')->delete();

    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified'])->expectsOutputToContain('unchanged')->assertSuccessful();

    expect(NvdMirrorEntry::query()->count())->toBe(2);
});

it('downloads feeds to the default disk and skips them while the .meta is unchanged', function (): void {
    $json = NvdFiles::fixture();
    $meta = (string) file_get_contents(NvdFiles::FIXTURES.'/nvd-feed.meta');
    Http::fake([
        '*nvdcve-2.0-modified.meta' => Http::response($meta),
        '*nvdcve-2.0-modified.json.gz' => Http::response((string) gzencode($json)),
    ]);

    NvdFiles::artisan('nvd:mirror', ['--only' => 'modified'])->assertSuccessful();
    NvdFiles::artisan('nvd:mirror', ['--only' => 'modified'])->assertSuccessful();

    Storage::assertExists('nvd/feeds/nvdcve-2.0-modified.json.gz');
    expect(NvdMirrorEntry::query()->count())->toBe(3);
    Http::assertSentCount(3);
});

it('converges when a crash leaves a feed half read', function (): void {
    $json = NvdFiles::synthetic(1200);
    $dir = NvdFiles::directory([NvdFeeds::MODIFIED => $json]);
    $whole = (string) file_get_contents($dir.'/'.NvdFeeds::MODIFIED.'.json.gz');
    file_put_contents($dir.'/'.NvdFeeds::MODIFIED.'.json.gz', substr($whole, 0, intdiv(strlen($whole), 2)));

    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified'])->assertFailed();

    expect(NvdMirrorEntry::query()->count())->toBe(0)
        ->and(NvdFeed::query()->count())->toBe(0)
        ->and(NvdMirrorRun::query()->sole()->status)->toBe(ImportStatus::Failed);

    file_put_contents($dir.'/'.NvdFeeds::MODIFIED.'.json.gz', $whole);
    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified'])->assertSuccessful();
    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified', '--force' => true])->assertSuccessful();

    expect(NvdMirrorEntry::query()->count())->toBe(1200)->and(NvdFeed::query()->sole()->cve_count)->toBe(1200);
});

it('never replaces a newer Mirror row with an older feed', function (): void {
    app(NvdMirror::class)->store([NvdFiles::mirror(NvdFiles::cve('CVE-2024-00001', '2024-06-01T00:00:00.000'))]);

    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly(NvdFiles::synthetic(1, '2024-01-01T00:00:00.000')), '--only' => 'modified'])->assertSuccessful();

    expect(NvdMirrorEntry::query()->findOrFail('CVE-2024-00001')->last_modified->format('Y-m-d'))->toBe('2024-06-01');
});

it('streams a large feed in bounded memory', function (): void {
    [$dir, $size] = NvdFiles::streamed(30000);
    gc_collect_cycles();
    $before = memory_get_peak_usage(true);

    NvdFiles::artisan('nvd:mirror', ['--file' => $dir, '--only' => 'modified'])->assertSuccessful();

    expect($size)->toBeGreaterThan(25_000_000)
        ->and(NvdMirrorEntry::query()->count())->toBe(30000)
        ->and(memory_get_peak_usage(true) - $before)->toBeLessThan(12_000_000);
});
