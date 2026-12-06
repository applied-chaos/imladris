<?php

declare(strict_types=1);

use App\Tags\TagUse;
use Illuminate\Support\Facades\DB;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const BULK = TimelineScene::BASE.'/bulk';

/** @return list<string> */
function bulkHosts(ObservationScene $s, int $n): array
{
    $codes = [];
    for ($i = 1; $i <= $n; $i++) {
        $codes[] = $s->record('host', ['name' => "fs-0{$i}"]);
    }

    return $codes;
}

it('tags a selection of codes once, skipping records that already carry the Tag', function (): void {
    $s = ObservationScene::make();
    [$a, $b, $c] = bulkHosts($s, 3);
    $s->analyst->post(TimelineScene::BASE."/observations/{$a}/tags", ['name' => 'legal'])->assertOk();
    $before = DB::table('audit_log')->where('entity_type', 'tag_uses')->count();

    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'codes' => [$a, $b, $c], 'action' => 'add', 'name' => 'legal'])
        ->assertOk()->assertJson(['matched' => 3, 'changed' => 2, 'skipped' => 1]);

    expect(DB::table('audit_log')->where('entity_type', 'tag_uses')->count())->toBe($before + 2)
        ->and(TagUse::query()->count())->toBe(3);

    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'codes' => [$a, $b], 'action' => 'remove', 'name' => 'legal'])
        ->assertOk()->assertJson(['matched' => 2, 'changed' => 2, 'skipped' => 0]);
    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'codes' => [$a, $b], 'action' => 'remove', 'name' => 'legal'])
        ->assertOk()->assertJson(['changed' => 0, 'skipped' => 2]);
});

it('tags everything matching a filter', function (): void {
    $s = ObservationScene::make();
    bulkHosts($s, 2);
    $s->record('ip_address', ['address' => '203.0.113.9']);

    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'filter' => 'kind:host', 'action' => 'add', 'name' => 'triage'])
        ->assertOk()->assertJson(['matched' => 2, 'changed' => 2]);
});

it('is all or none: an unknown code applies nothing', function (): void {
    $s = ObservationScene::make();
    [$a] = bulkHosts($s, 1);

    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'codes' => [$a, 'HO-099'], 'action' => 'add', 'name' => 'legal'])->assertNotFound();
    expect(TagUse::query()->count())->toBe(0);
});

it('refuses more than 500 records and a missing selection', function (): void {
    $s = ObservationScene::make();
    $codes = array_map(static fn (int $i): string => sprintf('HO-%03d', $i), range(1, 501));

    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'codes' => $codes, 'action' => 'add', 'name' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('codes');
    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'action' => 'add', 'name' => 'x'])->assertUnprocessable();
    $s->analyst->post(BULK.'/tags', ['type' => 'events', 'filter' => 'kind:host', 'action' => 'add', 'name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('filter');
});

it('refuses a filter matching more than 500 records', function (): void {
    $s = ObservationScene::make();
    config(['bulk.max' => 2]);
    bulkHosts($s, 3);

    $s->analyst->post(BULK.'/tags', ['type' => 'observations', 'filter' => 'kind:host', 'action' => 'add', 'name' => 'x'])
        ->assertUnprocessable()->assertJsonValidationErrors('filter');
    expect(TagUse::query()->count())->toBe(0);
});

it('sets a Category on a selection, skipping records already in it, one audit row each', function (): void {
    $s = ObservationScene::make();
    [$a, $b] = bulkHosts($s, 2);
    $s->analyst->patch(TimelineScene::BASE."/observations/{$a}", ['version' => 1, 'category' => 'server'])->assertOk();
    $before = DB::table('audit_log')->where('entity_type', 'observations')->count();

    $s->analyst->post(BULK.'/category', ['type' => 'observations', 'codes' => [$a, $b], 'category' => 'server'])
        ->assertOk()->assertJson(['matched' => 2, 'changed' => 1, 'skipped' => 1]);
    expect(DB::table('audit_log')->where('entity_type', 'observations')->count())->toBe($before + 1);

    $s->analyst->post(BULK.'/category', ['type' => 'observations', 'codes' => [$a, $b], 'category' => null])
        ->assertOk()->assertJson(['changed' => 2]);
});

it('applies no Category when one record cannot take it', function (): void {
    $s = ObservationScene::make();
    [$a] = bulkHosts($s, 1);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);

    $s->analyst->post(BULK.'/category', ['type' => 'observations', 'codes' => [$a, $ip], 'category' => 'server'])
        ->assertUnprocessable()->assertJsonValidationErrors('category');
    $s->analyst->post(BULK.'/category', ['type' => 'findings', 'codes' => ['FD-001'], 'category' => 'server'])->assertUnprocessable()->assertJsonValidationErrors('type');
});

it('needs Analyst and refuses a closed Incident', function (): void {
    $s = ObservationScene::make();
    [$a] = bulkHosts($s, 1);
    $body = ['type' => 'observations', 'codes' => [$a], 'action' => 'add', 'name' => 'x'];

    $s->viewer->post(BULK.'/tags', $body)->assertForbidden();
    $s->outsider->post(BULK.'/tags', $body)->assertNotFound();
    $s->agent->post(BULK.'/tags', $body)->assertOk();

    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => 1])->assertOk();
    $s->analyst->post(BULK.'/tags', [...$body, 'action' => 'remove'])->assertStatus(423);
});

it('tags a mix of record types by code alone, all or none', function (): void {
    $s = ObservationScene::make();
    [$a] = bulkHosts($s, 1);
    $event = TimelineScene::event($s);

    $s->analyst->post(BULK.'/tags', ['codes' => [$a, $event], 'action' => 'add', 'name' => 'legal'])
        ->assertOk()->assertJson(['matched' => 2, 'changed' => 2]);
    $s->analyst->post(BULK.'/category', ['codes' => [$a, $event], 'category' => null])->assertOk();
    $s->analyst->post(BULK.'/tags', ['filter' => 'kind:host', 'action' => 'add', 'name' => 'x'])->assertUnprocessable()->assertJsonValidationErrors('type');
});
