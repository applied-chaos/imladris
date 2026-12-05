<?php

declare(strict_types=1);

use App\Models\Principal;
use App\ReferenceData\ImportStatus;
use App\ReferenceData\InvalidBundle;
use App\ReferenceData\ReferenceImport;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\Sources\KevCatalogue;
use App\ReferenceData\Sources\ReferenceSource;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\PendingCommand;
use Tests\Support\ReferenceScene;
use Tests\Support\StixBundles;
use Tests\Support\StixSchema;

use function Pest\Laravel\artisan;

const KEV_SAMPLE = __DIR__.'/../../Fixtures/reference/kev-sample.json';

/** @param array<string, string> $arguments */
function referenceImport(array $arguments): PendingCommand
{
    $command = artisan('reference-data:import', $arguments);
    assert($command instanceof PendingCommand);

    return $command;
}

beforeEach(function (): void {
    Storage::fake();
    Http::preventStrayRequests();
});

it('converts the KEV catalogue exactly as the CLI parser does', function (): void {
    $bundle = KevCatalogue::toStix((string) file_get_contents(KEV_SAMPLE));

    expect($bundle)->toEqual(json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/reference/kev-sample.stix.json'), true));
    expect(StixSchema::violations(json_encode($bundle, JSON_THROW_ON_ERROR)))->toBe([]);
});

it('refuses a file that is not the KEV catalogue', function (): void {
    KevCatalogue::toStix('{"type": "bundle"}');
})->throws(InvalidBundle::class, 'not the CISA KEV catalogue');

it('imports the KEV catalogue from a file as a Lead or Admin, with products', function (): void {
    $s = ReferenceScene::make();

    referenceImport(['source' => 'kev', '--file' => KEV_SAMPLE, '--as' => 'root'])
        ->expectsOutputToContain('2 vulnerability')
        ->assertSuccessful();

    $s->viewer->get('/api/reference-data/CVE-2026-139934')->assertOk()
        ->assertJsonPath('attributes.products', ['Microsoft Azure API Management (APIM)'])
        ->assertJsonPath('external_id', 'CVE-2026-139934');
    $import = ReferenceImport::query()->sole();
    expect($import->status)->toBe(ImportStatus::Succeeded)
        ->and($import->source)->toBe('CISA KEV catalogue (kev-sample.json)');
    Storage::assertDirectoryEmpty('reference-imports');
});

it('downloads the source when no file is given, and a rerun changes nothing', function (): void {
    ReferenceScene::make();
    Http::fake([(string) ReferenceSource::Attack->url() => Http::response(StixBundles::attack())]);

    referenceImport(['source' => 'attack', '--as' => 'lead'])->assertSuccessful();
    $before = ReferenceItem::query()->orderBy('code')->pluck('version', 'code')->all();
    referenceImport(['source' => 'attack', '--as' => 'lead'])->expectsOutputToContain('Nothing new or changed')->assertSuccessful();

    expect(ReferenceItem::query()->orderBy('code')->pluck('version', 'code')->all())->toBe($before)
        ->and(array_keys($before))->toContain('REF-AP-0001')
        ->and(ReferenceImport::query()->latest('created_at')->first()?->source)->toBe('MITRE ATT&CK Enterprise ('.ReferenceSource::Attack->url().')');
});

it('refuses an Author who may not change Reference Data, and loads nothing', function (string $username): void {
    ReferenceScene::make();

    referenceImport(['source' => 'kev', '--file' => KEV_SAMPLE, '--as' => $username])
        ->expectsOutputToContain('Lead or an Admin')
        ->assertFailed();

    expect(ReferenceImport::query()->count())->toBe(0)->and(ReferenceItem::query()->count())->toBe(0);
})->with(['analyst', 'nobody']);

it('reports a download that fails', function (): void {
    ReferenceScene::make();
    Http::fake([(string) ReferenceSource::Kev->url() => Http::response('gone', 503)]);

    referenceImport(['source' => 'kev', '--as' => 'root'])
        ->expectsOutputToContain('503')
        ->assertFailed();
    expect(ReferenceImport::query()->count())->toBe(0);
});

it('reads CVSS score, published date and products of Vulnerabilities from any STIX bundle', function (): void {
    $s = ReferenceScene::make();
    $file = tempnam(sys_get_temp_dir(), 'stix');
    file_put_contents($file, json_encode(['type' => 'bundle', 'id' => 'bundle--1', 'objects' => [[
        'type' => 'vulnerability', 'id' => 'vulnerability--9', 'name' => 'CVE-2020-0796',
        'external_references' => [['source_name' => 'cve', 'external_id' => 'CVE-2020-0796']],
        'cvss_score' => 10, 'published' => '2020-03-12', 'products' => ['Windows 10'],
    ]]], JSON_THROW_ON_ERROR));

    referenceImport(['source' => 'stix', '--file' => $file, '--as' => 'root'])->assertSuccessful();
    unlink($file);

    $s->viewer->get('/api/reference-data/CVE-2020-0796')->assertJsonPath('attributes.cvss_score', 10)
        ->assertJsonPath('attributes.published', '2020-03-12')->assertJsonPath('attributes.products', ['Windows 10']);
});

it('lets a later import clear a field of a kind that has no NVD keys', function (): void {
    ReferenceScene::make();
    $path = __DIR__.'/../../Fixtures/reference/attack-software.stix.json';
    $lead = Principal::query()->where('username', 'lead')->first() ?? Principal::factory()->admin()->create(['username' => 'root']);
    referenceImport(['source' => 'stix', '--file' => $path, '--as' => $lead->username])->assertSuccessful();
    expect(ReferenceItem::query()->where('name', 'Cobalt Strike')->sole()->details['platforms'])->toBe(['Windows']);

    $bundle = json_decode((string) file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    assert(is_array($bundle) && is_array($bundle['objects']));
    $bundle['objects'] = array_map(static function (mixed $object): mixed {
        if (is_array($object) && ($object['name'] ?? '') === 'Cobalt Strike') {
            unset($object['x_mitre_platforms']);
        }

        return $object;
    }, $bundle['objects']);
    $edited = tempnam(sys_get_temp_dir(), 'stix');
    file_put_contents($edited, json_encode($bundle, JSON_THROW_ON_ERROR));
    referenceImport(['source' => 'stix', '--file' => $edited, '--as' => $lead->username])->assertSuccessful();
    unlink($edited);

    expect(ReferenceItem::query()->where('name', 'Cobalt Strike')->sole()->details['platforms'] ?? [])->toBe([]);
});
