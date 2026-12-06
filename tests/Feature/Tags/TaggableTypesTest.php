<?php

declare(strict_types=1);

use App\Evidence\Evidence;
use App\Evidence\NamedMember;
use App\Models\Principal;
use App\Observations\Observation;
use App\ReferenceData\ReferenceItem;
use App\Tags\Taggable;
use App\Tags\TagUse;
use Illuminate\Support\Facades\DB;
use Tests\Support\ActionScene;
use Tests\Support\Api;
use Tests\Support\IndicatorScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const TT = TimelineScene::BASE;

function taggableScene(): ObservationScene
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $cite = [['evidence' => 'EV-001', 'locator' => 'line 4', 'excerpt' => 'logon ok']];
    $host = $s->record('host', ['name' => 'fs-01']);
    $other = $s->record('host', ['name' => 'dc-01']);
    $actor = $s->record('threat_actor', ['name' => 'HERON-7']);
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    $s->analyst->post(TT.'/findings', ['statement' => 'Beaconing'])->assertCreated();
    IndicatorScene::indicator($s);
    ActionScene::action($s);
    $s->analyst->post(TT.'/relationships', ['type' => 'related-to', 'source' => $host, 'target' => $other, 'citations' => $cite])->assertCreated();
    $s->analyst->post(TT."/observations/{$host}/verdicts", ['verdict' => 'suspicious', 'confidence' => 60, 'citations' => $cite])->assertCreated();
    $s->analyst->post(TT.'/reference-links', ['type' => 'uses', 'source' => $actor, 'reference' => 'T1566', 'citations' => $cite])->assertCreated();
    TimelineScene::skew($s, $host, 60)->assertOk();

    return $s;
}

/** @return array<string, array{string, string, string}> segment, code, JSON path of the tags on a read of the record */
function taggableReads(): array
{
    return [
        'finding' => ['findings', 'FD-001', 'findings/FD-001|tags'],
        'indicator' => ['indicators', 'IN-001', 'indicators/IN-001|indicator.tags'],
        'action' => ['actions', 'CA-001', 'actions/CA-001|action.tags'],
        'relationship' => ['relationships', 'RL-001', 'relationships/RL-001|tags'],
        'verdict' => ['verdicts', 'VD-001', 'verdicts/VD-001|tags'],
        'reference link' => ['reference-links', 'LK-001', 'reference-links|0.tags'],
        'evidence' => ['evidence', 'EV-001', 'evidence/EV-001|tags'],
        'clock skew' => ['clock-skews', 'CS-001', 'clock-skews|0.tags'],
    ];
}

it('tags and untags every taggable type, shows the Tags on its reads and never bumps its version', function (string $segment, string $code, string $read): void {
    $s = taggableScene();
    [$path, $key] = explode('|', $read);
    $url = TT."/{$segment}/{$code}/tags";
    $type = Taggable::fromSegment($segment);
    $table = (new ($type->model()))->getTable();
    $version = static fn (): mixed => DB::table($table)->where('code', $code)->value('version');
    $before = $version();

    $s->analyst->post($url, ['name' => 'key'])->assertOk()->assertJsonPath('0.name', 'key')->assertJsonPath('0.scope', 'system');
    $s->analyst->post($url, ['name' => 'needs-legal', 'color' => 'blue'])->assertOk()->assertJsonCount(2);
    $s->analyst->post($url, ['name' => 'needs-legal'])->assertOk()->assertJsonCount(2);

    $read = $s->viewer->get(TT."/{$path}")->assertOk();
    expect($read->json($key.'.*.name'))->toBe(['key', 'needs-legal']);
    expect($version())->toBe($before);

    $s->analyst->delete("{$url}/needs-legal")->assertOk()->assertJsonCount(1);
    $s->analyst->delete("{$url}/needs-legal")->assertOk();
    expect($s->viewer->get(TT."/{$path}")->json($key.'.*.name'))->toBe(['key']);
    expect(TagUse::query()->count())->toBe(1);
})->with(taggableReads());

it('gates writes by role and Incident for every taggable type, and 404s unknown codes', function (string $segment, string $code): void {
    $s = taggableScene();
    $url = TT."/{$segment}/{$code}/tags";

    $s->viewer->post($url, ['name' => 'x'])->assertForbidden();
    $s->viewer->delete("{$url}/key")->assertForbidden();
    $s->outsider->post($url, ['name' => 'x'])->assertNotFound();
    $s->agent->post($url, ['name' => 'key'])->assertOk();
    $prefix = explode('-', $code)[0];
    $s->analyst->post(TT."/{$segment}/{$prefix}-099/tags", ['name' => 'x'])->assertNotFound();
    expect(TagUse::query()->count())->toBe(1);
})->with(array_map(static fn (array $row): array => [$row[0], $row[1]], taggableReads()));

it('answers 423 on a closed Incident for every taggable type', function (): void {
    $s = taggableScene();
    $s->lead->post(TT.'/status', ['status' => 'closed', 'version' => $s->lead->get(TT)->json('version'), 'reason' => 'done'])->assertOk();

    foreach (taggableReads() as [$segment, $code]) {
        $s->analyst->post(TT."/{$segment}/{$code}/tags", ['name' => 'key'])->assertStatus(423);
        $s->analyst->delete(TT."/{$segment}/{$code}/tags/key")->assertStatus(423);
    }
});

it('keeps a record\'s Tags to its own Incident and writes audit rows on tag_uses only', function (): void {
    $s = taggableScene();
    $before = DB::table('audit_log')->where('entity_type', 'findings')->count();
    $s->analyst->post(TT.'/findings/FD-001/tags', ['name' => 'key'])->assertOk();

    $s->lead->post('/api/incidents', ['title' => 'Other'])->assertCreated();
    $s->lead->post('/api/incidents/INC-0002/findings/FD-001/tags', ['name' => 'key'])->assertNotFound();
    expect(DB::table('audit_log')->where('entity_type', 'findings')->count())->toBe($before)
        ->and(DB::table('audit_log')->where('entity_type', 'tag_uses')->count())->toBe(1);
});

it('hides Tags from non-named members on Restricted Evidence and refuses them tagging it', function (): void {
    $s = taggableScene();
    $url = TT.'/evidence/EV-001/tags';
    $s->analyst->post($url, ['name' => 'key'])->assertOk();

    $evidence = Evidence::query()->where('code', 'EV-001')->firstOrFail();
    $lead = Principal::query()->where('username', 'lead')->firstOrFail();
    NamedMember::query()->create(['incident_id' => $evidence->incident_id, 'evidence_id' => $evidence->id, 'principal_id' => $lead->id, 'author_id' => $evidence->author_id]);

    $stub = $s->analyst->get(TT.'/evidence/EV-001')->assertOk()->assertJsonPath('view', 'restricted');
    expect($stub->json())->not->toHaveKey('tags');
    $row = array_values(array_filter(Api::rows($s->analyst->get(TT.'/evidence')), static fn (array $e): bool => $e['code'] === 'EV-001'));
    expect($row[0])->not->toHaveKey('tags')->and(json_encode($row[0]))->not->toContain('key');

    $s->analyst->post($url, ['name' => 'needs-legal'])->assertForbidden();
    $s->analyst->delete("{$url}/key")->assertForbidden();
    expect(TagUse::query()->count())->toBe(1);

    $s->lead->get(TT.'/evidence/EV-001')->assertOk()->assertJsonPath('view', 'full')->assertJsonPath('tags.0.name', 'key');
    $s->lead->post($url, ['name' => 'needs-legal'])->assertOk()->assertJsonCount(2);
    $s->lead->delete("{$url}/needs-legal")->assertOk()->assertJsonCount(1);
});

it('cannot tag Reference Data items', function (): void {
    $s = taggableScene();
    $item = $s->lead->post('/api/reference-data', ['kind' => 'threat_actor', 'name' => 'HERON-9'])->assertCreated();
    $code = Json::string($item, 'code');
    expect(array_map(static fn (Taggable $t): string => $t->model(), Taggable::cases()))->not->toContain(ReferenceItem::class);
    $s->analyst->post(TT."/reference-data/{$code}/tags", ['name' => 'key'])->assertNotFound();
    $s->analyst->post("/api/reference-data/{$code}/tags", ['name' => 'key'])->assertNotFound();
    expect(fn () => Taggable::of(ReferenceItem::query()->firstOrFail()))->toThrow(InvalidArgumentException::class);
});

it('gives the survivor the union of both Observations\' Tags on a Merge and reverses only what it added', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-01b']);
    foreach (['key', 'shared'] as $name) {
        $s->analyst->post(TT."/observations/{$a}/tags", ['name' => $name])->assertOk();
    }
    foreach (['shared', 'only-absorbed', 'a:b'] as $name) {
        $s->analyst->post(TT."/observations/{$b}/tags", ['name' => $name])->assertOk();
    }
    $names = static fn (string $code): array => Json::column($s->viewer->get(TT."/observations/{$code}"), 'name', 'tags');

    $merge = $s->lead->post(TT."/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    expect($names($a))->toBe(['a:b', 'key', 'only-absorbed', 'shared']);
    expect(TagUse::query()->where('taggable_id', Observation::query()->where('code', $b)->value('id'))->count())->toBe(3);

    $s->lead->delete(TT."/observations/{$a}/tags/a:b")->assertOk();
    $s->lead->post(TT.'/merges/'.Json::string($merge, 'id').'/reverse')->assertOk();

    expect($names($a))->toBe(['key', 'shared']);
    expect($names($b))->toBe(['a:b', 'only-absorbed', 'shared']);
});
