<?php

declare(strict_types=1);

use App\Observations\Observation;
use App\Observations\Relationship;
use App\Records\ReviewState;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const MERGE_BASE = '/api/incidents/INC-0001';

/** @return array{0: ObservationScene, 1: string, 2: string} a scene with two Hosts and EV-001 */
function twoHosts(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();

    return [$s, $s->record('host', ['name' => 'fs-01', 'os' => 'Windows 2019']), $s->record('host', ['name' => 'fs-01.corp', 'os' => 'Windows 2022', 'host_type' => 'virtual'])];
}

/**
 * @param  array<string, string>  $resolutions
 * @return array<string, mixed>
 */
function mergeBody(string $absorbed, string $into, array $resolutions = []): array
{
    return [...ObservationScene::mergeVersions($absorbed, $into), 'into' => $into, 'resolutions' => $resolutions, 'citations' => [['evidence' => 'EV-001', 'locator' => 'row 4', 'excerpt' => 'same serial']]];
}

it('previews a Merge without recording anything', function (): void {
    [$s, $a, $b] = twoHosts();
    ObservationScene::relate($b, $a);
    $service = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $b]);
    $s->record('exposure', ['target' => $service, 'weakness' => 'weak ciphers']);

    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk()
        ->assertJsonPath('survivor.code', $a)->assertJsonPath('absorbed.code', $b);
    expect($preview->json('fields'))->toBe([
        ['field' => 'name', 'survivor' => 'fs-01', 'absorbed' => 'fs-01.corp', 'state' => 'conflict'],
        ['field' => 'os', 'survivor' => 'Windows 2019', 'absorbed' => 'Windows 2022', 'state' => 'conflict'],
        ['field' => 'host_type', 'survivor' => null, 'absorbed' => 'virtual', 'state' => 'absorbed_only'],
    ])->and(array_column(Json::rows($preview, 'moves'), 'count', 'name'))->toBe(['relationships' => 0, 'references' => 1, 'exposures' => 0, 'verdicts' => 0, 'citations' => 0, 'events' => 0, 'clock_skews' => 0, 'actions' => 0, 'indicators' => 0, 'tags' => 0]);
    expect(DB::table('observation_merges')->count())->toBe(0)
        ->and(Observation::query()->where('code', $b)->value('merged_into_id'))->toBeNull();
});

it('merges: resolves conflicts, tombstones the duplicate, records duplicate-of with Citations and moves what hung off it', function (): void {
    [$s, $a, $b] = twoHosts();
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);
    ObservationScene::relate($ip, $b, 'assigned-to');
    $service = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $b]);
    $exposure = $s->record('exposure', ['target' => $service, 'weakness' => 'weak ciphers']);
    $s->analyst->post(MERGE_BASE."/observations/{$b}/citations", ['evidence' => 'EV-001'])->assertCreated();

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a))->assertUnprocessable();
    $merged = $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'absorbed']))->assertCreated()
        ->assertJsonPath('absorbed', $b)->assertJsonPath('survivor.code', $a)->assertJsonPath('survivor.attributes.os', 'Windows 2022')
        ->assertJsonPath('survivor.attributes.host_type', 'virtual')->assertJsonPath('survivor.name', 'fs-01')
        ->assertJsonPath('duplicate_of.type', 'duplicate-of')->assertJsonPath('duplicate_of.source.code', $b)->assertJsonPath('duplicate_of.target.code', $a)
        ->assertJsonPath('duplicate_of.citations.0.locator', 'row 4')->assertJsonPath('duplicate_of.review_state', 'accepted');
    expect(array_column(Json::rows($merged, 'moves'), 'count', 'name'))->toBe(['relationships' => 1, 'references' => 1, 'exposures' => 0, 'verdicts' => 0, 'citations' => 1, 'events' => 0, 'clock_skews' => 0, 'actions' => 0, 'indicators' => 0, 'tags' => 0]);

    $s->get("observations/{$b}")->assertOk()->assertJsonPath('merged_into', $a)->assertJsonPath('citations', []);
    $s->get("observations/{$a}")->assertJsonPath('citations.0.evidence', 'EV-001')->assertJsonPath('incoming.0.type', 'assigned-to')->assertJsonPath('incoming.0.source.code', $ip);
    expect(Json::column($s->get('observations'), 'code'))->not->toContain($b);
    $s->get("observations/{$service}")->assertJsonPath('attributes.host', $a);
    $s->get("observations/{$exposure}")->assertJsonPath('attributes.target', $service);
    expect(Relationship::query()->where('type', 'duplicate-of')->count())->toBe(1);
});

it('refuses to edit, re-merge or recreate a merged Observation', function (): void {
    [$s, $a, $b] = twoHosts();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated();

    $s->analyst->patch(MERGE_BASE."/observations/{$b}", ['version' => 2, 'os' => 'x'])->assertConflict();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a))->assertNotFound();
    $s->analyst->post(MERGE_BASE.'/observations', ['kind' => 'host', 'name' => 'fs-01.corp'])->assertConflict()
        ->assertJsonPath('message', "Already recorded in this Incident as {$b}, merged into {$a}.");
    $s->get("observations/{$a}/merge-preview?into={$b}")->assertUnprocessable()->assertJsonValidationErrors('into');
});

it('requires one supporting Citation of citable Evidence', function (): void {
    [$s, $a, $b] = twoHosts();
    $keep = ['name' => 'survivor', 'os' => 'survivor'];

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => $keep])->assertUnprocessable()->assertJsonValidationErrors('citations');
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => $keep, 'citations' => []])->assertUnprocessable();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => $keep, 'citations' => [['evidence' => 'EV-001', 'stance' => 'refutes']]])->assertUnprocessable();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => $keep, 'citations' => [['evidence' => 'EV-404']]])->assertUnprocessable();
    expect(Observation::query()->where('code', $b)->value('merged_into_id'))->toBeNull()
        ->and(DB::table('relationships')->count())->toBe(0);
});

it('refuses unresolved, unknown or impossible resolutions and mismatched pairs', function (): void {
    [$s, $a, $b] = twoHosts();
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor']))->assertUnprocessable()->assertJsonValidationErrors('resolutions');
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor', 'host_type' => 'survivor']))->assertUnprocessable();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'bogus', 'os' => 'survivor']))->assertUnprocessable();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $ip))->assertUnprocessable();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $b))->assertUnprocessable();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, 'HO-099'))->assertUnprocessable();
});

it('keeps both text values when asked', function (): void {
    [$s, $a, $b] = twoHosts();

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'both']))->assertCreated()
        ->assertJsonPath('survivor.attributes.os', 'Windows 2019; Windows 2022');
});

it('keeps the union of list values when asked', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01', 'mac_addresses' => ['00:11:22:33:44:55', '00:11:22:33:44:66']]);
    $b = $s->record('host', ['name' => 'fs-01.corp', 'mac_addresses' => ['00:11:22:33:44:66', '00:11:22:33:44:77']]);

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'mac_addresses' => 'both']))->assertCreated()
        ->assertJsonPath('survivor.attributes.mac_addresses', ['00:11:22:33:44:55', '00:11:22:33:44:66', '00:11:22:33:44:77']);
});

it('merges Services that collide on the survivor, and an Exposure moves with them', function (): void {
    [$s, $a, $b] = twoHosts();
    $mine = $s->record('service', ['port' => 445, 'protocol' => 'tcp', 'host' => $a, 'product' => 'Samba']);
    $theirs = $s->record('service', ['port' => 445, 'protocol' => 'tcp', 'host' => $b, 'product' => 'Samba 4']);
    $other = $s->record('service', ['port' => 3389, 'protocol' => 'tcp', 'host' => $b]);
    $exposure = $s->record('exposure', ['target' => $theirs, 'weakness' => 'SMB signing off']);

    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk();
    $references = array_values(array_filter(Json::rows($preview, 'moves'), static fn (array $m): bool => $m['name'] === 'references'))[0];
    expect($references['count'])->toBe(2)->and($references['collisions'])->toBe([['absorbed' => $theirs, 'survivor' => $mine]]);

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated();

    $s->get("observations/{$theirs}")->assertJsonPath('merged_into', $mine);
    $s->get("observations/{$other}")->assertJsonPath('attributes.host', $a);
    $s->get("observations/{$exposure}")->assertJsonPath('attributes.target', $mine);
    $s->get("observations/{$mine}")->assertJsonPath('attributes.product', 'Samba');
});

it('drops Relationships the survivor already has and the one joining the pair', function (): void {
    [$s, $a, $b] = twoHosts();
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);
    $same = ObservationScene::relate($ip, $a, 'assigned-to');
    $dup = ObservationScene::relate($ip, $b, 'assigned-to');
    $between = ObservationScene::relate($a, $b);
    $moving = ObservationScene::relate($ip, $b, 'communicates-with');

    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated();

    expect(Relationship::query()->pluck('code')->all())->toContain($same->code, $moving->code)
        ->and(Relationship::query()->pluck('code')->all())->not->toContain($dup->code, $between->code)
        ->and($moving->fresh()?->target_id)->toBe(Observation::query()->where('code', $a)->value('id'));
});

it('lists proposed claims that would move so the reviewer knows', function (): void {
    [$s, $a, $b] = twoHosts();
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);
    ObservationScene::relate($ip, $b, 'assigned-to', ReviewState::Proposed);

    $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk()
        ->assertJsonPath('proposed.0.code', 'RL-001')->assertJsonPath('proposed.0.author', 'analyst')->assertJsonPath('proposed.0.author_kind', 'human');
});

it('reverses a Merge completely and only once', function (): void {
    [$s, $a, $b] = twoHosts();
    $ip = $s->record('ip_address', ['address' => '10.0.0.5']);
    $onB = ObservationScene::relate($ip, $b, 'assigned-to');
    $onA = ObservationScene::relate($ip, $a, 'assigned-to');
    $mine = $s->record('service', ['port' => 445, 'protocol' => 'tcp', 'host' => $a]);
    $theirs = $s->record('service', ['port' => 445, 'protocol' => 'tcp', 'host' => $b]);
    $other = $s->record('service', ['port' => 22, 'protocol' => 'tcp', 'host' => $b]);
    $exposure = $s->record('exposure', ['target' => $theirs, 'weakness' => 'SMB signing off']);
    $s->analyst->post(MERGE_BASE."/observations/{$b}/citations", ['evidence' => 'EV-001'])->assertCreated();
    $before = Observation::query()->whereIn('code', [$a, $b])->orderBy('code')->get(['code', 'name', 'details', 'natural_key'])->toArray();

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'absorbed', 'os' => 'absorbed']))->assertCreated(), 'id');
    $s->get("observations/{$a}")->assertJsonPath('name', 'fs-01.corp');

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertOk()->assertJsonPath('reversed', true)->assertJsonPath('reversed_by', 'analyst')
        ->assertJsonPath('absorbed', $b)->assertJsonPath('survivor', $a);

    expect(Observation::query()->whereIn('code', [$a, $b])->orderBy('code')->get(['code', 'name', 'details', 'natural_key'])->toArray())->toBe($before);
    $s->get("observations/{$b}")->assertJsonPath('merged_into', null)->assertJsonCount(1, 'citations')->assertJsonPath('incoming.0.code', $onB->code);
    $s->get("observations/{$a}")->assertJsonCount(0, 'citations')->assertJsonPath('incoming.0.code', $onA->code);
    $s->get("observations/{$theirs}")->assertJsonPath('merged_into', null)->assertJsonPath('attributes.host', $b);
    $s->get("observations/{$other}")->assertJsonPath('attributes.host', $b);
    $s->get("observations/{$exposure}")->assertJsonPath('attributes.target', $theirs);
    expect(Relationship::query()->where('type', 'duplicate-of')->count())->toBe(0)
        ->and(array_column(Json::rows($s->get("observations/{$b}/merges")), 'reversed'))->toBe([true]);

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertConflict();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated();
});

it('refuses to reverse while a later Merge of the survivor stands', function (): void {
    [$s, $a, $b] = twoHosts();
    $c = $s->record('host', ['name' => 'fs-03']);
    $first = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated(), 'id');
    $second = Json::string($s->analyst->post(MERGE_BASE."/observations/{$a}/merge", mergeBody($a, $c, ['name' => 'survivor']))->assertCreated(), 'id');

    $s->analyst->post(MERGE_BASE."/merges/{$first}/reverse")->assertConflict();
    $s->analyst->post(MERGE_BASE."/merges/{$second}/reverse")->assertOk();
    $s->analyst->post(MERGE_BASE."/merges/{$first}/reverse")->assertOk();
});

it('is for people who can write: Viewers cannot merge, Agents cannot merge or reverse', function (): void {
    [$s, $a, $b] = twoHosts();

    $s->viewer->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a))->assertForbidden();
    $s->outsider->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a))->assertNotFound();
    $s->agent->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a))->assertForbidden();
    $s->viewer->get(MERGE_BASE."/observations/{$b}/merge-preview?into={$a}")->assertOk();

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated(), 'id');
    $s->agent->post(MERGE_BASE."/merges/{$merge}/reverse")->assertForbidden();
    $s->viewer->post(MERGE_BASE."/merges/{$merge}/reverse")->assertForbidden();
    $s->outsider->post(MERGE_BASE."/merges/{$merge}/reverse")->assertNotFound();
});

it('lists the Merges an Observation took part in, newest first', function (): void {
    [$s, $a, $b] = twoHosts();
    $c = $s->record('host', ['name' => 'fs-03']);
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated();
    $s->analyst->post(MERGE_BASE."/observations/{$c}/merge", mergeBody($c, $a, ['name' => 'survivor']))->assertCreated();

    $rows = Json::rows($s->get("observations/{$a}/merges"));
    expect(array_column($rows, 'absorbed'))->toBe([$c, $b])
        ->and($rows[0]['survivor'])->toBe($a)->and($rows[0]['duplicate_of'])->toBe('RL-002')->and($rows[0]['merged_by'])->toBe('analyst');
    expect(Json::rows($s->get("observations/{$b}/merges")))->toHaveCount(1);
});

it('moves Verdicts to the survivor and puts them back on reverse', function (): void {
    [$s, $a, $b] = twoHosts();
    $mine = Json::string($s->analyst->post(MERGE_BASE."/observations/{$a}/verdicts", ['verdict' => 'benign', 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'code');
    $theirs = Json::string($s->agent->post(MERGE_BASE."/observations/{$b}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'code');

    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk();
    expect(array_column(Json::rows($preview, 'moves'), 'count', 'name')['verdicts'])->toBe(1)
        ->and(Json::column($preview, 'code', 'proposed'))->toBe([$theirs]);

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated(), 'id');
    expect(Json::column($s->get("verdicts?observation={$a}"), 'code'))->toBe([$mine, $theirs])
        ->and(Json::column($s->get("verdicts?observation={$b}"), 'code'))->toBe([]);
    $s->get("verdicts/{$theirs}")->assertJsonCount(1, 'citations');

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertOk();
    expect(Json::column($s->get("verdicts?observation={$a}"), 'code'))->toBe([$mine])
        ->and(Json::column($s->get("verdicts?observation={$b}"), 'code'))->toBe([$theirs]);
});

it('moves Threat Actor links to the survivor, drops ones it already has, and restores both on reverse', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->lead->post('/api/reference-data', ['kind' => 'intrusion_set', 'name' => 'Grey Heron'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Valid Accounts', 'external_id' => 'T1078'])->assertCreated();
    $a = $s->record('threat_actor', ['name' => 'HERON-7']);
    $b = $s->record('threat_actor', ['name' => 'heron seven']);
    $link = static fn (string $source, string $reference, ?Api $as = null): string => Json::string(($as ?? $s->analyst)->post(MERGE_BASE.'/reference-links', ['type' => 'uses', 'source' => $source, 'reference' => $reference, 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'code');
    $link($a, 'T1566');
    $moves = $link($b, 'T1078');
    $dupe = $link($b, 'T1566');
    $merge = [...mergeBody($b, $a, ['name' => 'survivor']), 'into' => $a];

    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk();
    $links = array_column(Json::rows($preview, 'moves'), null, 'name')['reference_links'];
    expect($links['count'])->toBe(1)->and($links['collisions'])->toBe([['absorbed' => $dupe, 'survivor' => 'LK-001']]);

    $id = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", $merge)->assertCreated(), 'id');
    expect(Json::column($s->get("reference-links?source={$a}"), 'code'))->toBe(['LK-001', $moves])
        ->and(Json::column($s->get('reference-links'), 'code'))->toBe(['LK-001', $moves]);

    $s->analyst->post(MERGE_BASE."/merges/{$id}/reverse")->assertOk();
    expect(Json::column($s->get("reference-links?source={$a}"), 'code'))->toBe(['LK-001'])
        ->and(Json::column($s->get("reference-links?source={$b}"), 'code'))->toBe([$moves, $dupe]);
});

it('answers 409 with the current Observation when either version is stale, and merges nothing', function (): void {
    [$s, $a, $b] = twoHosts();
    $body = mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']);
    $versions = ObservationScene::mergeVersions($b, $a);

    $stale = $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...$body, 'version' => $versions['version'] + 1])->assertConflict();
    expect($stale->json('current.code'))->toBe($b)->and($stale->json('current.version'))->toBe($versions['version']);
    $survivor = $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...$body, 'into_version' => $versions['into_version'] + 1])->assertConflict();
    expect($survivor->json('current.code'))->toBe($a);
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", [...$body, 'version' => null])->assertUnprocessable()->assertJsonValidationErrors('version');
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", array_diff_key($body, ['into_version' => 0]))->assertUnprocessable()->assertJsonValidationErrors('into_version');
    expect(DB::table('observation_merges')->count())->toBe(0);

    $s->analyst->patch(MERGE_BASE."/observations/{$a}", ['version' => $versions['into_version'], 'attributes' => ['os' => 'Windows 2025']])->assertOk();
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", $body)->assertConflict()->assertJsonPath('current.code', $a);
    $s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated();
});

it('moves a Mutex on the absorbed Host to the survivor, merges a twin, and restores both on reverse', function (): void {
    [$s, $a, $b] = twoHosts();
    $moved = $s->record('mutex', ['name' => 'Global\only-on-b', 'host' => $b]);
    $theirs = $s->record('mutex', ['name' => 'Global\both', 'host' => $b]);
    $mine = $s->record('mutex', ['name' => 'Global\both', 'host' => $a]);

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated(), 'id');
    $s->get("observations/{$moved}")->assertJsonPath('attributes.host', $a);
    $s->get("observations/{$theirs}")->assertJsonPath('merged_into', $mine);

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertOk();
    $s->get("observations/{$moved}")->assertJsonPath('attributes.host', $b);
    $s->get("observations/{$theirs}")->assertJsonPath('merged_into', null);
});

it('moves a Registry Key on the absorbed Host to the survivor, merges a twin, and restores both on reverse', function (): void {
    [$s, $a, $b] = twoHosts();
    $key = 'HKEY_LOCAL_MACHINE\\Software\\Run';
    $moved = $s->record('registry_key', ['host' => $b, 'key' => $key, 'value_name' => 'only-on-b']);
    $theirs = $s->record('registry_key', ['host' => $b, 'key' => $key, 'value_name' => 'both']);
    $mine = $s->record('registry_key', ['host' => $a, 'key' => $key, 'value_name' => 'both']);

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$b}/merge", mergeBody($b, $a, ['name' => 'survivor', 'os' => 'survivor']))->assertCreated(), 'id');
    $s->get("observations/{$moved}")->assertJsonPath('attributes.host', $a);
    $s->get("observations/{$theirs}")->assertJsonPath('merged_into', $mine);

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertOk();
    $s->get("observations/{$moved}")->assertJsonPath('attributes.host', $b);
    $s->get("observations/{$theirs}")->assertJsonPath('merged_into', null);
});

it('repoints a flow from the absorbed IP Address to the survivor and restores it on reverse', function (): void {
    [$s] = twoHosts();
    $keep = $s->record('ip_address', ['address' => '203.0.113.9']);
    $gone = $s->record('ip_address', ['address' => '203.0.113.10']);
    $peer = $s->record('ip_address', ['address' => '10.0.0.5']);
    $flow = $s->record('network_traffic', ['src' => $peer, 'dst' => $gone, 'dst_port' => 443, 'protocols' => ['tcp'], 'start' => '2026-11-28T01:00:00Z']);

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$gone}/merge", mergeBody($gone, $keep, ['address' => 'survivor']))->assertCreated(), 'id');
    $s->get("observations/{$flow}")->assertJsonPath('attributes.dst', $keep);

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertOk();
    $s->get("observations/{$flow}")->assertJsonPath('attributes.dst', $gone);
});

it('repoints Email Message references when two Email Addresses merge, and restores them on reverse', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $keep = $s->record('email_address', ['value' => 'a@evil.example', 'display_name' => 'Alice']);
    $dupe = $s->record('email_address', ['value' => 'a@evil.net', 'display_name' => 'A']);
    $other = $s->record('email_address', ['value' => 'x@corp.example']);
    $msg = $s->record('email_message', ['from' => $dupe, 'to' => [$other, $dupe], 'message_id' => 'm1@x']);

    $merge = Json::string($s->analyst->post(MERGE_BASE."/observations/{$dupe}/merge", mergeBody($dupe, $keep, ['value' => 'survivor', 'display_name' => 'survivor']))->assertCreated(), 'id');
    $s->get("observations/{$msg}")->assertJsonPath('attributes.from', $keep)->assertJsonPath('attributes.to', [$other, $keep]);

    $s->analyst->post(MERGE_BASE."/merges/{$merge}/reverse")->assertOk();
    $s->get("observations/{$msg}")->assertJsonPath('attributes.from', $dupe)->assertJsonPath('attributes.to', [$other, $dupe]);
});
