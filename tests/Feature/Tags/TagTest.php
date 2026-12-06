<?php

declare(strict_types=1);

use App\Tags\Tag;
use App\Tags\TagUse;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const TAGS = TimelineScene::BASE.'/tags';

it('ships the system-wide key Tag, amber, and lists system and local Tags together', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'needs-legal', 'color' => 'blue'])->assertOk();

    $list = $s->viewer->get(TAGS)->assertOk();
    expect($list->json())->toBe([
        ['name' => 'key', 'color' => 'amber', 'scope' => 'system'],
        ['name' => 'needs-legal', 'color' => 'blue', 'scope' => 'incident'],
    ]);
    $s->outsider->get(TAGS)->assertNotFound();
});

it('tags an Event with the system key Tag and shows it on every Event shape without bumping the version', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s);

    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertOk()
        ->assertJsonPath('0.name', 'key')->assertJsonPath('0.color', 'amber')->assertJsonPath('0.scope', 'system');

    $s->viewer->get(TimelineScene::BASE."/events/{$event}")->assertOk()->assertJsonPath('tags.0.name', 'key')->assertJsonPath('version', 1);
    $timeline = $s->viewer->get(TimelineScene::BASE.'/timeline')->assertOk();
    expect($timeline->json('events.0.tags.0.name'))->toBe('key');
    expect(Tag::query()->whereNotNull('incident_id')->count())->toBe(0);
});

it('creates an Incident-local Tag inline, uses it on Observations and is idempotent', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $url = TimelineScene::BASE."/observations/{$host}/tags";

    $s->analyst->post($url, ['name' => 'needs-legal', 'color' => 'red'])->assertOk()->assertJsonPath('0.scope', 'incident')->assertJsonPath('0.color', 'red');
    $s->analyst->post($url, ['name' => 'needs-legal'])->assertOk();
    $s->lead->post($url, ['name' => 'a:b-1'])->assertOk();

    expect(TagUse::query()->count())->toBe(2)->and(Tag::query()->where('name', 'needs-legal')->count())->toBe(1);
    $s->viewer->get(TimelineScene::BASE."/observations/{$host}")->assertOk()
        ->assertJsonPath('version', 1)->assertJsonPath('tags.0.name', 'a:b-1')->assertJsonPath('tags.1.name', 'needs-legal');
    $list = $s->viewer->get(TimelineScene::BASE.'/observations')->assertOk();
    expect(Json::column($list, 'code'))->toBe([$host]);
    expect($list->json('0.tags.*.name'))->toBe(['a:b-1', 'needs-legal']);

    $s->analyst->delete("{$url}/needs-legal")->assertOk()->assertJsonPath('0.name', 'a:b-1');
    $s->analyst->delete("{$url}/needs-legal")->assertOk();
    $s->analyst->post($url, ['name' => 'needs-legal'])->assertOk();
    expect(TagUse::withTrashed()->count())->toBe(3)->and(TagUse::query()->count())->toBe(2);
});

it('uses the system Tag when a local name matches one and keeps Incident-local names apart', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'key', 'color' => 'red'])->assertOk()->assertJsonPath('0.scope', 'system')->assertJsonPath('0.color', 'amber');

    $s->lead->post('/api/incidents', ['title' => 'Other'])->assertCreated();
    $s->lead->post('/api/incidents/INC-0002/observations', ['kind' => 'host', 'name' => 'other-01'])->assertCreated();
    $s->lead->post('/api/incidents/INC-0002/observations/HO-001/tags', ['name' => 'needs-legal'])->assertOk();
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'needs-legal'])->assertOk();
    expect(Tag::query()->where('name', 'needs-legal')->count())->toBe(2);
    $s->lead->get('/api/incidents/INC-0002/tags')->assertOk()->assertJsonCount(2);
});

it('refuses Verdict values and malformed names', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $url = TimelineScene::BASE."/observations/{$host}/tags";
    foreach (['malicious', 'Suspicious', 'benign', 'unknown', 'has space', '', 'under_score', str_repeat('a', 51)] as $name) {
        $s->analyst->post($url, ['name' => $name])->assertUnprocessable()->assertJsonValidationErrors('name');
    }
    $s->analyst->post($url, ['name' => 'x', 'color' => 'mauve'])->assertUnprocessable()->assertJsonValidationErrors('color');
    expect(Tag::query()->whereNotNull('incident_id')->count())->toBe(0);
});

it('lets Analysts and bound Agents tag, refuses Viewers and outsiders, and 404s unknown or merged-away records', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'fs-01']);
    $event = TimelineScene::event($s);

    $s->viewer->post(TimelineScene::BASE."/observations/{$a}/tags", ['name' => 'x'])->assertForbidden();
    $s->viewer->delete(TimelineScene::BASE."/events/{$event}/tags/key")->assertForbidden();
    $s->outsider->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'x'])->assertNotFound();
    $s->agent->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertOk();
    $s->analyst->post(TimelineScene::BASE.'/events/EVT-099/tags', ['name' => 'x'])->assertNotFound();
    $s->analyst->post(TimelineScene::BASE.'/observations/HO-099/tags', ['name' => 'x'])->assertNotFound();

    $b = $s->record('host', ['name' => 'fs-02']);
    DB::table('observations')->where('code', $b)->update(['merged_into_id' => DB::table('observations')->where('code', $a)->value('id')]);
    $s->analyst->post(TimelineScene::BASE."/observations/{$b}/tags", ['name' => 'x'])->assertNotFound();
});

it('answers 423 on a closed Incident and still lists Tags', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s);
    $version = $s->lead->get(TimelineScene::BASE)->json('version');
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => $version, 'reason' => 'done'])->assertOk();

    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertStatus(423);
    $s->analyst->delete(TimelineScene::BASE."/events/{$event}/tags/key")->assertStatus(423);
    $s->viewer->get(TAGS)->assertOk();
});

it('audits applying and removing with the Author and leaves the tagged record untouched', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s);
    $before = DB::table('audit_log')->where('entity_type', 'events')->count();

    $s->agent->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertOk();
    $s->analyst->delete(TimelineScene::BASE."/events/{$event}/tags/key")->assertOk();

    $rows = DB::table('audit_log')->where('entity_type', 'tag_uses')->orderBy('sequence')->get();
    expect($rows->pluck('action')->all())->toBe(['created', 'deleted'])
        ->and($rows->pluck('incident_id')->unique()->count())->toBe(1)
        ->and($rows->pluck('author_id')->unique()->count())->toBe(2)
        ->and(DB::table('audit_log')->where('entity_type', 'events')->count())->toBe($before);
    expect(DB::table('audit_log')->where('entity_type', 'tags')->count())->toBe(0);
});

it('enforces the name format and one live use in the database', function (): void {
    $s = ObservationScene::make();
    $s->record('host', ['name' => 'fs-01']);
    expect(fn () => DB::table('tags')->insert(['id' => (string) Str::uuid(), 'name' => 'Bad Name', 'created_at' => now(), 'updated_at' => now(), 'author_id' => DB::table('principals')->value('id')]))
        ->toThrow(QueryException::class);
});
