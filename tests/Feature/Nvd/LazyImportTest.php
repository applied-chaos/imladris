<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Nvd\NvdMirror;
use App\Nvd\NvdMirrorEntry;
use App\Nvd\NvdVulnerabilities;
use App\ReferenceData\ReferenceItem;
use App\Stix\Ids;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Bundles;
use Tests\Support\NvdFiles;
use Tests\Support\ObservationScene;

const API_URL = 'https://services.nvd.nist.gov/rest/json/cves/2.0*';

beforeEach(function (): void {
    Storage::fake();
    Http::preventStrayRequests();
    NvdFiles::year();
});

afterEach(fn () => NvdFiles::cleanup());

function loadedMirror(): void
{
    NvdFiles::artisan('nvd:mirror', ['--file' => NvdFiles::modifiedOnly(), '--only' => 'modified'])->assertSuccessful();
}

/** @return TestResponse<Response> */
function exposure(ObservationScene $s, string $cve): TestResponse
{
    return $s->analyst->post('/api/incidents/INC-0001/observations', ['kind' => 'exposure', 'target' => 'HO-001', 'vulnerability' => $cve]);
}

it('creates the item from the Mirror when an Exposure names an unseen CVE', function (): void {
    loadedMirror();
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'web-01']);

    exposure($s, 'cve-2021-41773')->assertCreated()->assertJsonPath('attributes.vulnerability', 'CVE-2021-41773');

    $item = ReferenceItem::query()->where('external_id', 'CVE-2021-41773')->sole();
    expect($item->code)->toBe('REF-VU-0001')
        ->and($item->stix_id)->toBe(Ids::own('vulnerability', 'CVE-2021-41773'))
        ->and($item->author_id)->toBe(Principal::query()->where('username', 'analyst')->value('id'))
        ->and($item->description)->toStartWith('A flaw was found')
        ->and($item->details['cvss_score'])->toBe(7.5)
        ->and($item->details['cwe'])->toBe(['CWE-22'])
        ->and($item->details['vuln_status'])->toBe('Analyzed')
        ->and($item->details['cpes'])->toHaveCount(2);
});

it('lets an Agent cause the import, recorded in its name', function (): void {
    loadedMirror();
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'web-01']);

    exposure($s, 'CVE-2020-0796')->assertCreated();
    $s->agent->post('/api/incidents/INC-0001/observations', ['kind' => 'exposure', 'target' => 'HO-001', 'vulnerability' => 'CVE-2021-41773'])->assertCreated();

    expect(ReferenceItem::query()->where('external_id', 'CVE-2021-41773')->sole()->author_id)->toBe(Principal::query()->where('username', 'agent:triage-bot')->value('id'));
});

it('falls back to the CVE API and writes the answer back to the Mirror', function (): void {
    Http::fake([API_URL => Http::response(NvdFiles::fixture('nvd-api-cve-2024-3400.json'))]);
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fw-01']);

    exposure($s, 'CVE-2024-3400')->assertCreated();
    exposure($s, 'CVE-2024-3400')->assertConflict();

    Http::assertSentCount(1);
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'cveId=CVE-2024-3400'));
    expect(NvdMirrorEntry::query()->findOrFail('CVE-2024-3400')->vuln_status)->toBe('Analyzed')
        ->and(ReferenceItem::query()->where('external_id', 'CVE-2024-3400')->sole()->details['cvss_score'])->toEqual(10);
});

it('refuses a CVE the Mirror lacks when NVD cannot be reached, and one NVD does not know', function (): void {
    Http::fake([API_URL => fn () => throw new ConnectionException('down')]);
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fw-01']);

    exposure($s, 'CVE-2024-3400')->assertUnprocessable()
        ->assertJsonPath('errors.vulnerability.0', fn (string $m): bool => str_contains($m, 'not in the NVD Mirror and NVD could not be reached'));

    expect(ReferenceItem::query()->count())->toBe(0);
});

it('refuses a CVE NVD does not know', function (): void {
    Http::fake([API_URL => Http::response(['vulnerabilities' => []])]);
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fw-01']);

    exposure($s, 'CVE-2024-9999')->assertUnprocessable()->assertJsonPath('errors.vulnerability.0', 'CVE-2024-9999 is not known to NVD.');
});

it('refuses a Rejected CVE on the field that named it', function (): void {
    loadedMirror();
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'web-01']);

    exposure($s, 'CVE-2019-0001')->assertUnprocessable()->assertJsonPath('errors.vulnerability.0', 'CVE-2019-0001 is Rejected in NVD.');
});

it('keeps both key sets when KEV and NVD name one CVE, in either order', function (): void {
    $kev = __DIR__.'/../../Fixtures/reference/kev-sample.json';
    app(NvdMirror::class)->store([NvdFiles::mirror(NvdFiles::cve('CVE-2026-139934'))]);
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'web-01']);
    $root = Principal::factory()->admin()->create(['username' => 'root']);

    NvdFiles::artisan('reference-data:import', ['source' => 'kev', '--file' => $kev, '--as' => 'root'])->assertSuccessful();
    $before = ReferenceItem::query()->where('external_id', 'CVE-2026-139934')->sole();
    expect($before->details)->not->toHaveKey('vuln_status')->and($before->details['products'])->toBe(['Microsoft Azure API Management (APIM)']);

    exposure($s, 'CVE-2026-139934')->assertCreated();
    $merged = ReferenceItem::query()->where('external_id', 'CVE-2026-139934')->sole();
    expect($merged->id)->toBe($before->id)
        ->and($merged->details['products'])->toBe(['Microsoft Azure API Management (APIM)'])
        ->and($merged->details['vuln_status'])->toBe('Analyzed')
        ->and($merged->details['cvss_score'])->toBe(7.5)
        ->and($merged->description)->toStartWith('Microsoft Azure API Management');

    NvdFiles::artisan('reference-data:import', ['source' => 'kev', '--file' => $kev, '--as' => $root->username])->assertSuccessful();
    $again = ReferenceItem::query()->where('external_id', 'CVE-2026-139934')->sole();
    expect($again->details['cvss_score'])->toBe(7.5)->and($again->details['products'])->toBe(['Microsoft Azure API Management (APIM)']);
});

it('imports the CVEs a Reference Link and a Course of Action name', function (): void {
    loadedMirror();
    $s = ObservationScene::make();
    $s->record('threat_actor', ['name' => 'APT-X']);

    $s->analyst->post('/api/incidents/INC-0001/reference-links', ['type' => 'targets', 'source' => 'TA-001', 'reference' => 'CVE-2021-41773'])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/actions', ['name' => 'Patch', 'targets' => [['relation' => 'remediates', 'code' => 'CVE-2020-0796']]])->assertCreated();

    expect(ReferenceItem::query()->pluck('external_id')->sort()->values()->all())->toBe(['CVE-2020-0796', 'CVE-2021-41773']);
});

it('imports the CVEs a bundle names before its transaction, refusing the bundle for an unknown one', function (): void {
    loadedMirror();
    $s = ObservationScene::make();
    $bundle = fn (string $cve): array => Bundles::make([
        Bundles::host('h1', 'web-01'),
        ['type' => 'observation', 'id' => 'e1', 'data' => ['kind' => 'exposure', 'target' => 'h1', 'vulnerability' => $cve]],
    ]);

    Http::fake([API_URL => Http::response(['vulnerabilities' => []])]);
    $refused = Bundles::push($s->analyst, $bundle('CVE-2024-9999'))->assertUnprocessable();
    expect(Bundles::problems($refused))->toContain('record e1: CVE-2024-9999 is not known to NVD.');
    expect(ReferenceItem::query()->count())->toBe(0);

    Bundles::push($s->analyst, $bundle('CVE-2021-41773'))->assertCreated();
    expect(ReferenceItem::query()->where('external_id', 'CVE-2021-41773')->exists())->toBeTrue();
});

it('imports a CVE found by a full-id search and lists nothing for an unknown one', function (): void {
    loadedMirror();
    $s = ObservationScene::make();

    $s->viewer->get('/api/reference-data?kind=vulnerability&q=cve-2020-0796')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('items.0.external_id', 'CVE-2020-0796');

    Http::fake([API_URL => Http::response(['vulnerabilities' => []])]);
    $s->viewer->get('/api/reference-data?kind=vulnerability&q=CVE-2024-9999')->assertOk()->assertJsonPath('total', 0);
});

it('names the list index of a CVE it refuses', function (): void {
    loadedMirror();
    $lead = Principal::factory()->admin()->create();
    $errors = [];

    try {
        app(NvdVulnerabilities::class)->ensure(['CVE-2020-0796', 'CVE-2019-0001', 'nope'], $lead);
    } catch (ValidationException $e) {
        $errors = array_keys($e->errors());
    }

    expect($errors)->toBe(['cves.2', 'cves.1']);
});

/** @return array<string, mixed> */
function softwareExposureBundle(string $cve, string $evidenceSha): array
{
    return Bundles::make([[
        'type' => 'observation',
        'id' => 'enr_nvd_SW-001_'.$cve,
        'data' => ['kind' => 'exposure', 'target' => 'SW-001', 'vulnerability' => $cve, 'status' => 'suspected', 'confidence' => 70],
        'citations' => [['evidence' => 'EV-001', 'sha256' => $evidenceSha, 'stance' => 'supports', 'locator' => $cve, 'excerpt' => "NVD lists {$cve} as applying to cpe:2.3:a:openbsd:openssh:9.2:*:*:*:*:*:*:*"]],
    ]], source: 'imladris enrich software');
}

it('lets an Agent propose an Exposure on Software for a CVE only the Mirror knows', function (): void {
    loadedMirror();
    $s = ObservationScene::make();
    expect($s->record('software', ['name' => 'httpd', 'product_version' => '2.4.49']))->toBe('SW-001');
    $evidence = ObservationScene::evidence();

    Bundles::push($s->agent, softwareExposureBundle('CVE-2021-41773', $evidence->sha256))->assertCreated();

    expect(ReferenceItem::query()->where('external_id', 'CVE-2021-41773')->sole()->author_id)
        ->toBe(Principal::query()->where('username', 'agent:triage-bot')->value('id'));
    $s->get('observations?kind=exposure')->assertOk()
        ->assertJsonPath('0.attributes.target', 'SW-001')
        ->assertJsonPath('0.attributes.vulnerability', 'CVE-2021-41773')
        ->assertJsonPath('0.review_state', 'proposed');
});

it('refuses the Software Exposure bundle naming the record when the CVE is in neither the Mirror nor NVD', function (): void {
    Http::fake([API_URL => fn () => throw new ConnectionException('down')]);
    $s = ObservationScene::make();
    $s->record('software', ['name' => 'httpd', 'product_version' => '2.4.49']);
    $evidence = ObservationScene::evidence();

    $refused = Bundles::push($s->agent, softwareExposureBundle('CVE-2021-41773', $evidence->sha256))->assertUnprocessable();

    expect(Bundles::problems($refused))->toContain('record enr_nvd_SW-001_CVE-2021-41773')
        ->and(ReferenceItem::query()->count())->toBe(0);
});
