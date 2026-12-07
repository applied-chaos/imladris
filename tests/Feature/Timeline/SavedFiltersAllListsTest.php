<?php

declare(strict_types=1);

use App\Filters\FilterList;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const ALL_FILTERS = TimelineScene::BASE.'/filters';

/** @return array<string, string> a valid query for each grammar list */
function queries(): array
{
    return [
        'observations' => 'kind:host state:accepted',
        'findings' => 'state:accepted confidence:>=50',
        'evidence' => 'status:registered',
        'indicators' => 'pattern_type:stix',
        'actions' => 'status:planned',
        'relationships' => 'type:uses',
        'verdicts' => 'verdict:malicious',
        'review' => 'state:proposed',
        'records' => 'state:accepted',
    ];
}

it('saves, lists, replaces and deletes a filter for every grammar list', function (string $list, string $query): void {
    $s = ObservationScene::make();

    $saved = $s->analyst->post(ALL_FILTERS, ['list' => $list, 'name' => 'Mine', 'query' => $query])->assertCreated()
        ->assertJsonPath('list', $list)->assertJsonPath('query', $query)->assertJsonPath('filters', null)->assertJsonPath('columns', [])
        ->assertJsonPath('version', 1)->assertJsonPath('saved_by', 'analyst');
    $id = Json::string($saved, 'id');

    $s->viewer->get(ALL_FILTERS.'?list='.$list)->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
    $s->viewer->get(ALL_FILTERS.'?list=timeline')->assertOk()->assertJsonCount(0);

    $s->lead->put(ALL_FILTERS."/{$id}", ['version' => 1, 'name' => 'Renamed', 'query' => $query.' foo', 'columns' => ['a']])->assertOk()
        ->assertJsonPath('name', 'Renamed')->assertJsonPath('query', $query.' foo')->assertJsonPath('columns', ['a'])->assertJsonPath('version', 2)->assertJsonPath('list', $list);
    $s->analyst->put(ALL_FILTERS."/{$id}", ['version' => 1, 'name' => 'Stale', 'query' => $query])->assertConflict()
        ->assertJsonPath('current.name', 'Renamed')->assertJsonPath('current.list', $list);

    $s->analyst->delete(ALL_FILTERS."/{$id}")->assertUnprocessable();
    $s->analyst->delete(ALL_FILTERS."/{$id}?version=2")->assertNoContent();
    $s->viewer->get(ALL_FILTERS.'?list='.$list)->assertJsonCount(0);
    expect(DB::table('audit_log')->where('entity_type', 'saved_filters')->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'updated', 'deleted']);
})->with(fn (): array => array_map(null, array_keys(queries()), array_values(queries())));

it('keeps names unique ignoring case per list, not across lists', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'Mine', 'query' => 'state:accepted'])->assertCreated();

    $s->analyst->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'mine', 'query' => 'state:accepted'])->assertConflict();
    $s->analyst->post(ALL_FILTERS, ['list' => 'evidence', 'name' => 'MINE', 'query' => 'status:registered'])->assertCreated();
    $s->analyst->post(TimelineScene::BASE.'/timeline/filters', ['name' => 'Mine'])->assertCreated();
    $other = $s->analyst->post(ALL_FILTERS, ['list' => 'evidence', 'name' => 'Other', 'query' => 'status:registered'])->assertCreated();
    $s->analyst->put(ALL_FILTERS.'/'.Json::string($other, 'id'), ['version' => 1, 'name' => 'mine', 'query' => 'status:registered'])->assertConflict();
});

it('refuses a query its list does not understand, nothing stored', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(ALL_FILTERS, ['list' => 'observations', 'name' => 'x', 'query' => 'nope:1'])->assertUnprocessable()->assertJsonValidationErrors('query');
    $s->analyst->post(ALL_FILTERS, ['list' => 'observations', 'name' => 'x', 'query' => 'kind:dance'])->assertUnprocessable()->assertJsonValidationErrors('query');
    $s->analyst->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'x', 'query' => 'kind:host'])->assertUnprocessable()->assertJsonValidationErrors('query');
    $s->analyst->post(ALL_FILTERS, ['list' => 'review', 'name' => 'x', 'query' => 'nope:1'])->assertUnprocessable()->assertJsonValidationErrors('query');
    $id = Json::string($s->analyst->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'ok', 'query' => 'state:accepted'])->assertCreated(), 'id');
    $s->analyst->put(ALL_FILTERS."/{$id}", ['version' => 1, 'name' => 'ok', 'query' => 'nope:1'])->assertUnprocessable()->assertJsonValidationErrors('query');

    foreach ([['name' => 'x', 'query' => 'a'], ['list' => 'nope', 'name' => 'x', 'query' => 'a'], ['list' => 'findings', 'name' => 'x'], ['list' => 'findings', 'name' => 'x', 'query' => ''], ['list' => 'findings', 'name' => 'x', 'query' => str_repeat('a', 2001)], ['list' => 'findings', 'name' => 'x', 'query' => 'a', 'filters' => ['host' => ['HO-001']]], ['list' => 'timeline', 'name' => 'x', 'query' => 'a']] as $body) {
        $s->analyst->post(ALL_FILTERS, $body)->assertUnprocessable();
    }
    expect(DB::table('saved_filters')->count())->toBe(1);
});

it('needs a known list to list and keeps the Timeline on its own routes', function (): void {
    $s = ObservationScene::make();

    $s->viewer->get(ALL_FILTERS)->assertUnprocessable();
    $s->viewer->get(ALL_FILTERS.'?list=nope')->assertUnprocessable();
    $s->analyst->post(ALL_FILTERS, ['list' => 'timeline', 'name' => 'T', 'filters' => ['host' => ['HO-001']], 'columns' => ['event']])->assertCreated()
        ->assertJsonPath('list', 'timeline')->assertJsonPath('query', null)->assertJsonPath('columns', ['time', 'event']);
    $s->analyst->post(TimelineScene::BASE.'/timeline/filters', ['name' => 'U', 'query' => 'a'])->assertUnprocessable();
    $s->viewer->get(ALL_FILTERS.'?list=timeline')->assertJsonCount(1);
    $s->viewer->get(TimelineScene::BASE.'/timeline/filters')->assertJsonCount(1);
});

it('lets Viewers read, Analysts write and answers 423 to writes on a closed Incident', function (): void {
    $s = ObservationScene::make();
    $id = Json::string($s->analyst->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'x', 'query' => 'state:accepted'])->assertCreated(), 'id');

    $s->viewer->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'y', 'query' => 'state:accepted'])->assertForbidden();
    $s->viewer->delete(ALL_FILTERS."/{$id}?version=1")->assertForbidden();
    $s->outsider->get(ALL_FILTERS.'?list=findings')->assertNotFound();

    $version = $s->lead->get(TimelineScene::BASE)->json('version');
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => $version, 'reason' => 'done'])->assertOk();
    $s->analyst->post(ALL_FILTERS, ['list' => 'findings', 'name' => 'z', 'query' => 'state:accepted'])->assertStatus(423);
    $s->analyst->put(ALL_FILTERS."/{$id}", ['version' => 1, 'name' => 'z', 'query' => 'state:accepted'])->assertStatus(423);
    $s->analyst->delete(ALL_FILTERS."/{$id}?version=1")->assertStatus(423);
    $s->viewer->get(ALL_FILTERS.'?list=findings')->assertOk()->assertJsonCount(1);
});

it('migrates existing Timeline rows into the timeline list with their columns', function (): void {
    $s = ObservationScene::make();
    $incident = DB::table('incidents')->value('id');
    $author = DB::table('principals')->value('id');
    $id = (string) Str::uuid();
    DB::table('saved_filters')->insert(['id' => $id, 'incident_id' => $incident, 'author_id' => $author, 'name' => 'Old', 'filters' => '{}', 'columns' => '["time","event"]', 'created_at' => now(), 'updated_at' => now()]);

    expect(Schema::hasColumns('saved_filters', ['list', 'query']))->toBeTrue()
        ->and(DB::table('saved_filters')->where('id', $id)->value('list'))->toBe(FilterList::Timeline->value)
        ->and(DB::table('saved_filters')->where('id', $id)->value('query'))->toBeNull();
    $s->viewer->get(TimelineScene::BASE.'/timeline/filters')->assertJsonPath('0.name', 'Old')->assertJsonPath('0.columns', ['time', 'event']);
});
