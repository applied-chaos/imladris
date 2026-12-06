<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const FILTERS = TimelineScene::BASE.'/timeline/filters';

it('saves a filter with its columns and lists it by name', function (): void {
    $s = ObservationScene::make();

    $saved = $s->analyst->post(FILTERS, [
        'name' => 'Lateral movement', 'filters' => ['host' => ['HO-001'], 'review_state' => ['accepted'], 'time_from' => '2026-11-28T02:00:00Z', 'kind' => 'network', 'text' => 'rdp', 'citations' => 'cites'],
        'columns' => ['author', 'event'],
    ])->assertCreated()->assertJsonPath('name', 'Lateral movement')->assertJsonPath('columns', ['time', 'author', 'event'])->assertJsonPath('saved_by', 'analyst')->assertJsonPath('version', 1)
        ->assertJsonPath('filters.host', ['HO-001'])->assertJsonPath('filters.time_from', '2026-11-28T02:00:00Z')->assertJsonPath('filters.kind', ['network'])->assertJsonPath('filters.citations', 'cites');
    $s->analyst->post(FILTERS, ['name' => 'a first'])->assertCreated()->assertJsonPath('columns', ['time', 'precision', 'event', 'title', 'host', 'citations', 'review_state'])
        ->assertJsonPath('filters.citations', 'all')->assertJsonPath('filters.host', []);

    $list = $s->viewer->get(FILTERS)->assertOk();
    expect(Json::column($list, 'name'))->toBe(['a first', 'Lateral movement'])->and($list->json('1.id'))->toBe($saved->json('id'));
});

it('keeps a list of kinds and still loads a filter saved with a single kind', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(FILTERS, ['name' => 'Two', 'filters' => ['kind' => ['network', 'file']]])->assertCreated()->assertJsonPath('filters.kind', ['network', 'file']);
    $s->analyst->post(FILTERS, ['name' => 'Old'])->assertCreated();
    DB::table('saved_filters')->where('name', 'Old')->update(['filters' => json_encode(['kind' => 'execution', 'host' => []])]);

    $list = $s->viewer->get(FILTERS)->assertOk();
    expect($list->json((int) array_search('Old', Json::column($list, 'name'), true).'.filters.kind'))->toBe(['execution']);
});

it('keeps names unique ignoring case within the Incident', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(FILTERS, ['name' => 'Mine'])->assertCreated();

    $s->analyst->post(FILTERS, ['name' => 'mine'])->assertConflict();
    $other = $s->analyst->post(FILTERS, ['name' => 'Other'])->assertCreated();
    $s->analyst->put(FILTERS.'/'.Json::string($other, 'id'), ['version' => 1, 'name' => 'MINE'])->assertConflict();
    $s->analyst->put(FILTERS.'/'.Json::string($other, 'id'), ['version' => 1, 'name' => 'OTHER'])->assertOk();
});

it('validates the name, filters and columns', function (): void {
    $s = ObservationScene::make();

    foreach ([['name' => ''], ['name' => str_repeat('x', 101)], ['name' => 'x', 'columns' => ['nope']], ['name' => 'x', 'columns' => ['event', 'event']], ['name' => 'x', 'filters' => ['kind' => 'dance']], ['name' => 'x', 'filters' => ['time_from' => 'noon']], ['name' => 'x', 'version' => 1]] as $body) {
        $s->analyst->post(FILTERS, $body)->assertUnprocessable();
    }
    expect(DB::table('saved_filters')->count())->toBe(0);
});

it('replaces a filter by version and answers a stale one with the current', function (): void {
    $s = ObservationScene::make();
    $id = Json::string($s->analyst->post(FILTERS, ['name' => 'v1', 'filters' => ['host' => ['HO-001']]])->assertCreated(), 'id');

    $s->analyst->put(FILTERS."/{$id}", ['name' => 'v2'])->assertUnprocessable();
    $s->analyst->put(FILTERS."/{$id}", ['version' => 1, 'name' => 'v2', 'filters' => ['user_account' => ['UA-001']], 'columns' => ['event']])->assertOk()
        ->assertJsonPath('name', 'v2')->assertJsonPath('filters.host', [])->assertJsonPath('filters.user_account', ['UA-001'])->assertJsonPath('columns', ['time', 'event'])->assertJsonPath('version', 2);
    $s->lead->put(FILTERS."/{$id}", ['version' => 1, 'name' => 'v3'])->assertConflict()->assertJsonPath('current.name', 'v2')->assertJsonPath('current.version', 2);
});

it('deletes a filter by version, freeing its name', function (): void {
    $s = ObservationScene::make();
    $id = Json::string($s->analyst->post(FILTERS, ['name' => 'Gone'])->assertCreated(), 'id');

    $s->analyst->delete(FILTERS."/{$id}")->assertUnprocessable();
    $s->analyst->delete(FILTERS."/{$id}?version=2")->assertConflict()->assertJsonPath('current.id', $id);
    $s->analyst->delete(FILTERS."/{$id}?version=1")->assertNoContent();
    $s->viewer->get(FILTERS)->assertJsonCount(0);
    $s->analyst->post(FILTERS, ['name' => 'Gone'])->assertCreated();
    expect(DB::table('audit_log')->where('entity_type', 'saved_filters')->where('action', 'deleted')->count())->toBe(1);
});

it('lets Viewers read, Analysts write and hides the Incident from outsiders', function (): void {
    $s = ObservationScene::make();
    $id = Json::string($s->analyst->post(FILTERS, ['name' => 'x'])->assertCreated(), 'id');

    $s->viewer->get(FILTERS)->assertOk();
    $s->viewer->post(FILTERS, ['name' => 'y'])->assertForbidden();
    $s->viewer->put(FILTERS."/{$id}", ['version' => 1, 'name' => 'z'])->assertForbidden();
    $s->viewer->delete(FILTERS."/{$id}?version=1")->assertForbidden();
    $s->outsider->get(FILTERS)->assertNotFound();
    $s->outsider->post(FILTERS, ['name' => 'y'])->assertNotFound();
    $s->analyst->put(FILTERS.'/'.Str::uuid()->toString(), ['version' => 1, 'name' => 'z'])->assertNotFound();
});
