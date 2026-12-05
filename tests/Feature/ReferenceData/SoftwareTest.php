<?php

declare(strict_types=1);

use App\ReferenceData\ImportReferenceBundle;
use App\ReferenceData\ReferenceItem;
use App\ReferenceData\RefKind;
use App\ReferenceData\RelationType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Json;
use Tests\Support\ReferenceScene;

/**
 * @return array<array-key, int>
 */
function importSoftware(ReferenceScene $s): array
{
    $json = file_get_contents(base_path('tests/Fixtures/reference/attack-software.stix.json'));
    assert(is_string($json));
    $id = Json::string($s->lead->upload('/api/reference-data/imports', [], ['file' => UploadedFile::fake()->createWithContent('enterprise-attack.json', $json)])->assertStatus(202), 'id');
    app()->call([new ImportReferenceBundle($id), 'handle']);
    $counts = $s->lead->get("/api/reference-data/imports/{$id}")->assertOk()->assertJsonPath('status', 'succeeded')->json('counts');
    assert(is_array($counts));

    return array_map(static fn (mixed $n): int => is_int($n) ? $n : 0, $counts);
}

beforeEach(function (): void {
    Storage::fake();
    Queue::fake();
});

it('imports ATT&CK malware and tools with their relations, and a rerun changes nothing', function (): void {
    $s = ReferenceScene::make();

    expect(importSoftware($s))->toEqual(['threat_actor' => 0, 'intrusion_set' => 1, 'attack_pattern' => 1, 'vulnerability' => 0, 'malware' => 2, 'tool' => 1, 'relations' => 5]);
    expect(ReferenceItem::query()->whereIn('kind', [RefKind::Malware, RefKind::Tool])->orderBy('code')->pluck('stix_id', 'code')->all())
        ->toBe(['REF-MA-0001' => 'malware--sw-1', 'REF-MA-0002' => 'malware--sw-2', 'REF-TL-0001' => 'tool--sw-1']);
    $s->viewer->get('/api/reference-data/S0154')->assertOk()->assertJsonPath('code', 'REF-MA-0001')->assertJsonPath('attributes.aliases', ['Beacon'])
        ->assertJsonPath('attributes.platforms', ['Windows'])->assertJsonPath('attributes.is_family', true)->assertJsonPath('attributes.malware_types', ['remote-access-trojan'])
        ->assertJsonPath('uses.0.code', 'REF-AP-0001')->assertJsonPath('used_by.0.name', 'Grey Heron')->assertJsonPath('attack_patterns', 1);
    $s->viewer->get('/api/reference-data/REF-MA-0002')->assertOk()->assertJsonPath('external_id', null)->assertJsonPath('name', 'Qakbot');
    $s->viewer->get('/api/reference-data/S0029')->assertOk()->assertJsonPath('attributes.tool_types', ['remote-access'])->assertJsonPath('used_by.0.name', 'Grey Heron');
    $s->viewer->get('/api/reference-data?kind=malware')->assertOk()->assertJsonPath('counts.malware', 2)->assertJsonPath('counts.tool', 1)->assertJsonPath('total', 2);
    $s->viewer->get('/api/reference-data/REF-IS-01')->assertJsonPath('attack_patterns', 0)->assertJsonPath('uses.0.name', 'Cobalt Strike');

    expect(importSoftware($s))->toEqual(['threat_actor' => 0, 'intrusion_set' => 0, 'attack_pattern' => 0, 'vulnerability' => 0, 'malware' => 0, 'tool' => 0, 'relations' => 0]);
    expect(DB::table('reference_items')->count())->toBe(5)->and(DB::table('reference_relations')->count())->toBe(5)
        ->and(ReferenceItem::query()->max('version'))->toBe(1)
        ->and(DB::table('reference_relations')->where('type', 'variant-of')->count())->toBe(1);
});

it('adds Malware and Tools by hand, with the ATT&CK software id optional but checked when given', function (): void {
    $s = ReferenceScene::make();

    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Cobalt Strike', 'external_id' => 'S0154', 'attributes' => ['is_family' => true, 'malware_types' => ['remote-access-trojan'], 'aliases' => ['Beacon']]])
        ->assertCreated()->assertJsonPath('code', 'REF-MA-0001')->assertJsonPath('external_id', 'S0154')->assertJsonPath('attributes.is_family', true);
    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Qakbot', 'attributes' => ['is_family' => false]])
        ->assertCreated()->assertJsonPath('code', 'REF-MA-0002')->assertJsonPath('external_id', null)->assertJsonPath('attributes.is_family', false);
    $s->lead->post('/api/reference-data', ['kind' => 'tool', 'name' => 'rclone', 'attributes' => ['tool_types' => ['exfiltration']]])->assertCreated()->assertJsonPath('code', 'REF-TL-0001');
    $s->lead->post('/api/reference-data', ['kind' => 'tool', 'name' => 'PsExec', 'external_id' => 'S0029'])->assertCreated()->assertJsonPath('code', 'REF-TL-0002');

    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Bad', 'external_id' => 'T1566'])->assertUnprocessable()->assertJsonValidationErrors('external_id');
    $s->lead->post('/api/reference-data', ['kind' => 'tool', 'name' => 'Bad', 'external_id' => 'S12'])->assertUnprocessable()->assertJsonValidationErrors('external_id');
    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'qakbot'])->assertConflict();
    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Wrong', 'attributes' => ['tool_types' => ['x']]])->assertUnprocessable()->assertJsonValidationErrors('attributes');
    $s->lead->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Wrong', 'attributes' => ['is_family' => 'maybe']])->assertUnprocessable();

    $s->analyst->post('/api/reference-data', ['kind' => 'malware', 'name' => 'Nope'])->assertForbidden();
    $s->lead->patch('/api/reference-data/REF-MA-0002', ['version' => 1, 'attributes' => ['is_family' => true, 'platforms' => ['Windows']]])->assertOk()
        ->assertJsonPath('attributes.is_family', true)->assertJsonPath('attributes.platforms', ['Windows']);
    $s->viewer->get('/api/reference-data?kind=tool&q=psexec')->assertOk()->assertJsonPath('total', 1)->assertJsonPath('counts.malware', 2)->assertJsonPath('counts.tool', 2);
});

it('lets an Analyst propose a Malware item and a Lead accept it', function (): void {
    $s = ReferenceScene::make();

    $proposal = Json::string($s->analyst->post('/api/reference-data/proposals', ['action' => 'create', 'create' => ['kind' => 'malware', 'name' => 'Qakbot', 'attributes' => ['is_family' => true]]])->assertCreated(), 'id');
    $s->lead->post("/api/reference-data/proposals/{$proposal}/accept")->assertOk();

    $s->viewer->get('/api/reference-data/REF-MA-0001')->assertOk()->assertJsonPath('name', 'Qakbot');
});

it('relates software to Attack Patterns and to the sets that use it, and only where the kinds allow', function (): void {
    $s = ReferenceScene::make();
    foreach ([['malware', 'Cobalt Strike'], ['malware', 'Qakbot'], ['tool', 'PsExec'], ['intrusion_set', 'Grey Heron'], ['threat_actor', 'Unknown Crew']] as [$kind, $name]) {
        $s->lead->post('/api/reference-data', ['kind' => $kind, 'name' => $name])->assertCreated();
    }
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Remote Services', 'external_id' => 'T1021'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'tool', 'name' => 'rclone', 'external_id' => 'S1040'])->assertCreated();

    $s->lead->post('/api/reference-data/REF-MA-0001/relations', ['type' => 'uses', 'target' => 'T1021'])->assertCreated();
    $s->lead->post('/api/reference-data/REF-TL-0001/relations', ['type' => 'uses', 'target' => 'T1021'])->assertCreated();
    $s->lead->post('/api/reference-data/REF-IS-01/relations', ['type' => 'uses', 'target' => 'REF-MA-0001'])->assertCreated();
    $s->lead->post('/api/reference-data/REF-TA-01/relations', ['type' => 'uses', 'target' => 'S1040'])->assertCreated();
    $s->lead->post('/api/reference-data/REF-MA-0002/relations', ['type' => 'variant-of', 'target' => 'REF-MA-0001'])->assertCreated();

    $s->lead->post('/api/reference-data/REF-MA-0001/relations', ['type' => 'uses', 'target' => 'REF-TL-0001'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-TL-0001/relations', ['type' => 'variant-of', 'target' => 'REF-MA-0001'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-MA-0001/relations', ['type' => 'variant-of', 'target' => 'REF-TL-0001'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-AP-0001/relations', ['type' => 'uses', 'target' => 'REF-MA-0001'])->assertUnprocessable();
    $s->lead->post('/api/reference-data/REF-MA-0001/relations', ['type' => 'attributed-to', 'target' => 'REF-IS-01'])->assertUnprocessable();
    $s->viewer->get('/api/reference-data/REF-MA-0001')->assertJsonPath('used_by.0.name', 'Grey Heron');
    expect(RelationType::VariantOf->allows(RefKind::Malware, RefKind::Malware))->toBeTrue()
        ->and(RelationType::Uses->allows(RefKind::AttackPattern, RefKind::Malware))->toBeFalse();
});
