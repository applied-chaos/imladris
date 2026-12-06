<?php

declare(strict_types=1);

use App\Categories\Category;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\Json;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const CAT_BASE = '/api/incidents/INC-0001';

function categoryAdmin(): Api
{
    return Api::as(Principal::factory()->admin()->create(['username' => 'admin']));
}

function categoryId(string $subject, ?string $kind, string $name): string
{
    $id = Category::query()->where('subject', $subject)->where('kind', $kind)->where('name', $name)->value('id');
    assert(is_string($id));

    return $id;
}

it('seeds the agreed lists and nothing for other kinds', function (): void {
    $s = ObservationScene::make();
    $names = static fn (array $query): array => Json::column($s->viewer->get('/api/categories?'.http_build_query($query))->assertOk(), 'name');

    expect($names(['subject' => 'event']))->toHaveCount(19)->toContain('execution', 'detection', 'communication')
        ->and($names(['subject' => 'observation', 'kind' => 'host']))->toBe(['cloud-instance', 'domain-controller', 'jump-host', 'network-appliance', 'server', 'workstation'])
        ->and($names(['subject' => 'observation', 'kind' => 'user_account']))->toHaveCount(5)
        ->and($names(['subject' => 'observation', 'kind' => 'ip_address']))->toHaveCount(4)
        ->and($names(['subject' => 'observation', 'kind' => 'file']))->toHaveCount(6)
        ->and($names(['subject' => 'observation', 'kind' => 'domain_name']))->toBe([]);
    expect(Category::query()->count())->toBe(19 + 6 + 5 + 4 + 6);
    $s->outsider->get('/api/categories')->assertOk();
    $s->agent->get('/api/categories')->assertOk();
});

it('sets, changes and clears an Observation Category through the record, bumping its version', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01', 'category' => 'server']);
    $s->viewer->get(CAT_BASE."/observations/{$host}")->assertOk()->assertJsonPath('category', 'server')->assertJsonPath('category_retired', false)->assertJsonPath('version', 1);

    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 1, 'category' => 'domain-controller'])->assertOk()
        ->assertJsonPath('category', 'domain-controller')->assertJsonPath('version', 2)->assertJsonPath('name', 'fs-01');
    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 2, 'name' => 'fs-02'])->assertOk()->assertJsonPath('category', 'domain-controller');
    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 3, 'category' => null])->assertOk()->assertJsonPath('category', null)->assertJsonPath('version', 4);
    expect($s->viewer->get(CAT_BASE.'/observations')->json('0.category'))->toBeNull();

    $rows = DB::table('audit_log')->where('entity_type', 'observations')->where('action', 'updated')->orderBy('sequence')->get();
    expect($rows)->toHaveCount(3)->and($rows->first()?->after)->toContain('category_id');
});

it('refuses unknown categories, another kind\'s list and kinds with no list', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);

    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 1, 'category' => 'executable'])->assertUnprocessable()->assertJsonValidationErrors('category');
    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 1, 'category' => 'nonsense'])->assertUnprocessable();
    $s->analyst->post(CAT_BASE.'/observations', ['kind' => 'domain_name', 'name' => 'evil.example', 'category' => 'server'])->assertUnprocessable()->assertJsonValidationErrors('category');
    expect(DB::table('observations')->count())->toBe(1);
});

it('sets an Event Category, leaving kind alone', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s, ['kind' => 'authentication', 'category' => 'lateral-movement']);
    $s->viewer->get(CAT_BASE."/events/{$event}")->assertOk()->assertJsonPath('category', 'lateral-movement')->assertJsonPath('kind', 'authentication')->assertJsonPath('version', 1);

    $s->analyst->patch(CAT_BASE."/events/{$event}", ['version' => 1, 'category' => 'containment'])->assertOk()
        ->assertJsonPath('category', 'containment')->assertJsonPath('kind', 'authentication')->assertJsonPath('version', 2);
    expect($s->viewer->get(CAT_BASE.'/timeline')->json('events.0.category'))->toBe('containment');
    $s->analyst->patch(CAT_BASE."/events/{$event}", ['version' => 2, 'category' => 'server'])->assertUnprocessable();
    $s->analyst->patch(CAT_BASE."/events/{$event}", ['version' => 2, 'category' => null])->assertOk()->assertJsonPath('category', null);
});

it('lets Agents set a Category and refuses Viewers', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->agent->patch(CAT_BASE."/observations/{$host}", ['version' => 1, 'category' => 'workstation'])->assertOk()->assertJsonPath('category', 'workstation');
    $s->viewer->patch(CAT_BASE."/observations/{$host}", ['version' => 2, 'category' => 'server'])->assertForbidden();
    $event = TimelineScene::event($s);
    $s->viewer->patch(CAT_BASE."/events/{$event}", ['version' => 1, 'category' => 'impact'])->assertForbidden();
    $s->agent->patch(CAT_BASE."/events/{$event}", ['version' => 1, 'category' => 'impact'])->assertOk();
});

it('answers 423 on a closed Incident', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $event = TimelineScene::event($s);
    $version = $s->lead->get(CAT_BASE)->json('version');
    $s->lead->post(CAT_BASE.'/status', ['status' => 'closed', 'version' => $version, 'reason' => 'done'])->assertOk();

    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 1, 'category' => 'server'])->assertStatus(423);
    $s->analyst->patch(CAT_BASE."/events/{$event}", ['version' => 1, 'category' => 'impact'])->assertStatus(423);
    $s->viewer->get('/api/categories')->assertOk();
});

it('hides a retired Category from pickers, keeps it on records and refuses new uses', function (): void {
    $s = ObservationScene::make();
    $admin = categoryAdmin();
    $host = $s->record('host', ['name' => 'fs-01', 'category' => 'jump-host']);
    $other = $s->record('host', ['name' => 'fs-02']);

    $admin->patch('/api/settings/categories/'.categoryId('observation', 'host', 'jump-host'), ['version' => 1, 'retired' => true])->assertOk()->assertJsonPath('retired', true)->assertJsonPath('version', 2);

    expect(Json::column($s->viewer->get('/api/categories?subject=observation&kind=host'), 'name'))->not->toContain('jump-host')
        ->and(Json::column($s->viewer->get('/api/categories?subject=observation&kind=host&include_retired=1'), 'name'))->toContain('jump-host');
    $s->viewer->get(CAT_BASE."/observations/{$host}")->assertJsonPath('category', 'jump-host')->assertJsonPath('category_retired', true);
    $s->analyst->patch(CAT_BASE."/observations/{$host}", ['version' => 1, 'category' => 'jump-host', 'name' => 'fs-01b'])->assertOk()->assertJsonPath('category', 'jump-host');
    $s->analyst->patch(CAT_BASE."/observations/{$other}", ['version' => 1, 'category' => 'jump-host'])->assertUnprocessable()->assertJsonValidationErrors('category');
    $s->analyst->post(CAT_BASE.'/observations', ['kind' => 'host', 'name' => 'fs-03', 'category' => 'jump-host'])->assertUnprocessable();

    $admin->patch('/api/settings/categories/'.categoryId('observation', 'host', 'jump-host'), ['version' => 2, 'retired' => false])->assertOk();
    $s->analyst->patch(CAT_BASE."/observations/{$other}", ['version' => 1, 'category' => 'jump-host'])->assertOk();
});

it('manages the lists as an Admin only, with stale versions refused and no duplicates', function (): void {
    $s = ObservationScene::make();
    $admin = categoryAdmin();

    $s->lead->get('/api/settings/categories')->assertForbidden();
    $s->lead->post('/api/settings/categories', ['subject' => 'event', 'name' => 'x'])->assertForbidden();
    $s->lead->patch('/api/settings/categories/'.categoryId('event', null, 'impact'), ['version' => 1, 'retired' => true])->assertForbidden();

    $created = $admin->post('/api/settings/categories', ['subject' => 'observation', 'kind' => 'domain_name', 'name' => 'c2'])->assertCreated()
        ->assertJsonPath('subject', 'observation')->assertJsonPath('kind', 'domain_name')->assertJsonPath('retired', false)->assertJsonPath('version', 1);
    $admin->post('/api/settings/categories', ['subject' => 'observation', 'kind' => 'domain_name', 'name' => 'c2'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $admin->post('/api/settings/categories', ['subject' => 'observation', 'name' => 'c2'])->assertUnprocessable()->assertJsonValidationErrors('kind');
    $admin->post('/api/settings/categories', ['subject' => 'event', 'kind' => 'host', 'name' => 'c2'])->assertUnprocessable();
    $admin->post('/api/settings/categories', ['subject' => 'event', 'name' => 'Bad Name'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(CAT_BASE.'/observations', ['kind' => 'domain_name', 'name' => 'evil.example', 'category' => 'c2'])->assertCreated()->assertJsonPath('category', 'c2');

    $id = Json::string($created, 'id');
    $admin->patch("/api/settings/categories/{$id}", ['version' => 1, 'retired' => true])->assertOk();
    $admin->patch("/api/settings/categories/{$id}", ['version' => 1, 'retired' => false])->assertConflict()->assertJsonPath('current.retired', true);
    expect(Json::column($admin->get('/api/settings/categories'), 'name'))->toContain('c2');
    expect(DB::table('audit_log')->where('entity_type', 'categories')->whereNull('incident_id')->count())->toBe(2);
});

/**
 * @param  TestResponse<Response>  $preview
 * @return array<string, mixed>
 */
function categoryField(TestResponse $preview): array
{
    foreach (Json::rows($preview, 'fields') as $row) {
        if ($row['field'] === 'category') {
            return $row;
        }
    }

    return [];
}

/** @return array{0: ObservationScene, 1: string, 2: string} two Hosts and EV-001 */
function categoryHosts(?string $mine, ?string $theirs): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01', 'os' => 'Windows', ...($mine === null ? [] : ['category' => $mine])]);
    $b = $s->record('host', ['name' => 'fs-01.corp', 'os' => 'Windows', ...($theirs === null ? [] : ['category' => $theirs])]);

    return [$s, $a, $b];
}

/**
 * @param  array<string, string>  $resolutions
 * @return array<string, mixed>
 */
function categoryMerge(string $absorbed, string $into, array $resolutions = []): array
{
    return [...ObservationScene::mergeVersions($absorbed, $into), 'into' => $into, 'resolutions' => ['name' => 'survivor', ...$resolutions], 'citations' => [['evidence' => 'EV-001']]];
}

it('treats differing Categories as a Merge conflict that needs a resolution, and reverses it', function (): void {
    [$s, $a, $b] = categoryHosts('server', 'workstation');

    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk();
    expect(categoryField($preview))->toBe(['field' => 'category', 'survivor' => 'server', 'absorbed' => 'workstation', 'state' => 'conflict']);

    $s->analyst->post(CAT_BASE."/observations/{$b}/merge", categoryMerge($b, $a))->assertUnprocessable();
    $s->analyst->post(CAT_BASE."/observations/{$b}/merge", categoryMerge($b, $a, ['category' => 'both']))->assertUnprocessable();
    $merge = Json::string($s->analyst->post(CAT_BASE."/observations/{$b}/merge", categoryMerge($b, $a, ['category' => 'absorbed']))->assertCreated()->assertJsonPath('survivor.category', 'workstation'), 'id');

    $s->analyst->post(CAT_BASE."/merges/{$merge}/reverse")->assertOk();
    $s->get("observations/{$a}")->assertJsonPath('category', 'server');
    $s->get("observations/{$b}")->assertJsonPath('category', 'workstation')->assertJsonPath('merged_into', null);

    $s->analyst->post(CAT_BASE."/observations/{$b}/merge", categoryMerge($b, $a, ['category' => 'survivor']))->assertCreated()->assertJsonPath('survivor.category', 'server');
});

it('takes the only Category when one side has none, and keeps equal ones', function (): void {
    [$s, $a, $b] = categoryHosts(null, 'workstation');
    $s->analyst->post(CAT_BASE."/observations/{$b}/merge", categoryMerge($b, $a))->assertCreated()->assertJsonPath('survivor.category', 'workstation');
    $merge = DB::table('observation_merges')->value('id');
    assert(is_string($merge));
    $s->analyst->post(CAT_BASE."/merges/{$merge}/reverse")->assertOk();
    $s->get("observations/{$a}")->assertJsonPath('category', null);
});

it('keeps an equal Category without a resolution', function (): void {
    [$s, $a, $b] = categoryHosts('server', 'server');
    $preview = $s->get("observations/{$b}/merge-preview?into={$a}")->assertOk();
    expect(categoryField($preview)['state'])->toBe('identical');
    $s->analyst->post(CAT_BASE."/observations/{$b}/merge", categoryMerge($b, $a))->assertCreated()->assertJsonPath('survivor.category', 'server');
});
