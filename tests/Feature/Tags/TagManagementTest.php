<?php

declare(strict_types=1);

use App\Models\Principal;
use App\Tags\Tag;
use App\Tags\TagUse;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\ObservationScene;
use Tests\Support\TimelineScene;

const MANAGED = TimelineScene::BASE.'/tags';
const SYSTEM_TAGS = '/api/settings/tags';

function tagAdmin(): Api
{
    return Api::as(Principal::factory()->admin()->create(['username' => 'k.mensah']));
}

it('lets an Admin create, list, update and clear a system Tag, with 409 on a stale version', function (): void {
    $admin = tagAdmin();
    $admin->post(SYSTEM_TAGS, ['name' => '  Legal-Hold ', 'color' => 'red', 'exportable' => true])->assertCreated()
        ->assertJson(['name' => 'legal-hold', 'color' => 'red', 'scope' => 'system', 'exportable' => true, 'version' => 1, 'uses' => 0]);
    $admin->post(SYSTEM_TAGS, ['name' => 'plain'])->assertCreated()->assertJsonPath('exportable', false);

    expect($admin->get(SYSTEM_TAGS)->assertOk()->json('*.name'))->toBe(['key', 'legal-hold', 'plain']);

    $admin->patch(SYSTEM_TAGS.'/legal-hold', ['version' => 1, 'name' => 'hold', 'color' => null, 'exportable' => false])->assertOk()
        ->assertJson(['name' => 'hold', 'color' => null, 'exportable' => false, 'version' => 2]);
    $admin->patch(SYSTEM_TAGS.'/hold', ['version' => 1, 'color' => 'blue'])->assertConflict()
        ->assertJsonPath('current.version', 2)->assertJsonPath('current.name', 'hold');
    $admin->patch(SYSTEM_TAGS.'/nope', ['version' => 1, 'color' => 'blue'])->assertNotFound();
    $admin->post(SYSTEM_TAGS, ['name' => 'plain'])->assertUnprocessable()->assertJsonValidationErrors('name');
    expect(DB::table('audit_log')->where('entity_type', 'tags')->pluck('action')->all())->toContain('created', 'updated');
});

it('keeps system Tag management to Admins', function (): void {
    $user = Api::as(Principal::factory()->create());
    $user->get(SYSTEM_TAGS)->assertForbidden();
    $user->post(SYSTEM_TAGS, ['name' => 'x'])->assertForbidden();
    $user->patch(SYSTEM_TAGS.'/key', ['version' => 1, 'color' => 'blue'])->assertForbidden();
});

it('lets the built-in key Tag be recoloured but not renamed, and counts its uses', function (): void {
    $s = ObservationScene::make();
    $event = TimelineScene::event($s);
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertOk();
    $admin = tagAdmin();

    $admin->patch(SYSTEM_TAGS.'/key', ['version' => 1, 'name' => 'vip'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $admin->patch(SYSTEM_TAGS.'/key', ['version' => 1, 'name' => 'key', 'color' => 'blue', 'exportable' => true])->assertOk()
        ->assertJson(['name' => 'key', 'color' => 'blue', 'exportable' => true, 'uses' => 1]);
    expect(Tag::query()->find(Tag::KEY_ID)?->name)->toBe('key');
});

it('refuses clashes between system and local Tags in both directions, and Verdict values', function (): void {
    $s = ObservationScene::make();
    $admin = tagAdmin();
    $s->analyst->post(MANAGED, ['name' => 'local-a'])->assertCreated();
    $s->analyst->post(MANAGED, ['name' => 'local-a'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(MANAGED, ['name' => 'key'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(MANAGED, ['name' => 'Malicious'])->assertUnprocessable()->assertJsonValidationErrors('name');

    $admin->post(SYSTEM_TAGS, ['name' => 'local-a'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $admin->post(SYSTEM_TAGS, ['name' => 'benign'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $admin->post(SYSTEM_TAGS, ['name' => 'other'])->assertCreated();
    $admin->patch(SYSTEM_TAGS.'/other', ['version' => 1, 'name' => 'local-a'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(MANAGED, ['name' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('name');

    $s->lead->patch(MANAGED.'/local-a', ['version' => 1, 'name' => 'other'])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->lead->patch(MANAGED.'/local-a', ['version' => 1, 'name' => 'unknown'])->assertUnprocessable()->assertJsonValidationErrors('name');
});

it('shows a Tag by name to Viewers, system before local', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(MANAGED, ['name' => 'needs-legal', 'color' => 'blue'])->assertCreated()
        ->assertJson(['name' => 'needs-legal', 'color' => 'blue', 'scope' => 'incident', 'exportable' => false, 'version' => 1, 'uses' => 0]);

    $s->viewer->get(MANAGED.'/needs-legal')->assertOk()->assertJsonPath('scope', 'incident');
    $s->viewer->get(MANAGED.'/key')->assertOk()->assertJsonPath('scope', 'system');
    $s->viewer->get(MANAGED.'/missing')->assertNotFound();
    $s->outsider->get(MANAGED.'/key')->assertNotFound();
    $s->viewer->post(MANAGED, ['name' => 'x'])->assertForbidden();
    $s->agent->post(MANAGED, ['name' => 'by-agent'])->assertCreated();
});

it('lets a Lead rename and recolour a local Tag, with Analysts, Viewers and Agents refused', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(MANAGED, ['name' => 'needs-legal', 'color' => 'blue'])->assertCreated();

    $s->analyst->patch(MANAGED.'/needs-legal', ['version' => 1, 'color' => 'red'])->assertForbidden();
    $s->viewer->patch(MANAGED.'/needs-legal', ['version' => 1, 'color' => 'red'])->assertForbidden();
    $s->agent->patch(MANAGED.'/needs-legal', ['version' => 1, 'color' => 'red'])->assertForbidden();
    $s->outsider->patch(MANAGED.'/needs-legal', ['version' => 1, 'color' => 'red'])->assertNotFound();

    $s->lead->patch(MANAGED.'/needs-legal', ['version' => 1, 'name' => 'legal', 'color' => null])->assertOk()
        ->assertJson(['name' => 'legal', 'color' => null, 'version' => 2]);
    $s->lead->patch(MANAGED.'/legal', ['version' => 1, 'color' => 'red'])->assertConflict()
        ->assertJsonPath('current.version', 2)->assertJsonPath('current.name', 'legal');
    $s->lead->patch(MANAGED.'/key', ['version' => 1, 'color' => 'red'])->assertForbidden()->assertSee('managed by an Admin');
    $s->lead->patch(MANAGED.'/gone', ['version' => 1, 'color' => 'red'])->assertNotFound();
});

it('deletes a local Tag with its uses, audits each, and lets the name be created again', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $event = TimelineScene::event($s);
    $s->analyst->post(TimelineScene::BASE."/observations/{$host}/tags", ['name' => 'temp'])->assertOk();
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'temp'])->assertOk();
    $s->analyst->post(TimelineScene::BASE."/events/{$event}/tags", ['name' => 'key'])->assertOk();
    $s->viewer->get(MANAGED.'/temp')->assertJsonPath('uses', 2);
    $hostVersion = $s->viewer->get(TimelineScene::BASE."/observations/{$host}")->json('version');

    $s->analyst->delete(MANAGED.'/temp?version=1')->assertForbidden();
    $s->lead->delete(MANAGED.'/temp?version=9')->assertConflict()->assertJsonPath('current.uses', 2);
    $s->lead->delete(MANAGED.'/key?version=1')->assertForbidden();
    $s->lead->delete(MANAGED.'/temp?version=1')->assertOk()->assertExactJson(['uses_removed' => 2]);

    expect(TagUse::query()->count())->toBe(1)
        ->and($s->viewer->get(TimelineScene::BASE."/observations/{$host}")->json('tags'))->toBe([])
        ->and($s->viewer->get(TimelineScene::BASE."/observations/{$host}")->json('version'))->toBe($hostVersion);
    $s->viewer->get(MANAGED.'/temp')->assertNotFound();

    $tagId = DB::table('tags')->where('name', 'temp')->value('id');
    expect(DB::table('audit_log')->where('entity_type', 'tags')->where('entity_id', $tagId)->where('action', 'deleted')->count())->toBe(1);
    $useIds = DB::table('tag_uses')->where('tag_id', $tagId)->pluck('id')->all();
    $rows = DB::table('audit_log')->where('entity_type', 'tag_uses')->where('action', 'deleted')->whereIn('entity_id', $useIds)->get();
    expect($rows)->toHaveCount(2)->and($rows->pluck('entity_id')->sort()->values()->all())->toBe(collect($useIds)->sort()->values()->all());

    $s->analyst->post(MANAGED, ['name' => 'temp'])->assertCreated()->assertJsonPath('uses', 0)->assertJsonPath('version', 1);
});

it('answers 423 to Tag writes on a closed Incident but still shows Tags', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(MANAGED, ['name' => 'temp'])->assertCreated();
    $version = $s->lead->get(TimelineScene::BASE)->json('version');
    $s->lead->post(TimelineScene::BASE.'/status', ['status' => 'closed', 'version' => $version, 'reason' => 'done'])->assertOk();

    $s->analyst->post(MANAGED, ['name' => 'other'])->assertStatus(423);
    $s->lead->patch(MANAGED.'/temp', ['version' => 1, 'color' => 'red'])->assertStatus(423);
    $s->lead->delete(MANAGED.'/temp?version=1')->assertStatus(423);
    $s->viewer->get(MANAGED.'/temp')->assertOk();
});
