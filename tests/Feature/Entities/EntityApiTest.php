<?php

declare(strict_types=1);

use App\Entities\EntityKind;
use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;

use function Pest\Laravel\travel;

const ENTITIES = '/api/v1/entities';

it('registers an Entity at Revision 1 with its identifiers, audited', function (): void {
    $investigator = Estate::person();

    $response = Api::as($investigator)->post(ENTITIES, [
        ...Estate::body('WEB-03', [Estate::host('Web-03.Corp.Example', null, null, 'fqdn'), Estate::host('10.0.0.5', '2026-01-01T00:00:00Z', '2026-09-30T00:00:00Z', 'ip')]),
        'reason' => 'CMDB import',
    ])->assertCreated();

    expect($response->json('reference'))->toStartWith('ENT-')
        ->and($response->json('revision_number'))->toBe(1)
        ->and($response->json('reason'))->toBe('CMDB import')
        ->and($response->json('recorded_by'))->toBe($investigator->username)
        ->and($response->json('identifiers.0.value'))->toBe('web-03.corp.example')
        ->and($response->json('identifiers.1.valid_to'))->toBe('2026-09-30T00:00:00+00:00')
        ->and(DB::table('audit_log')->where('entity_type', 'entities')->where('entity_id', Json::string($response, 'id'))->pluck('action')->all())->toBe(['created']);
});

it('lets an Agent register inside an open Run, recording the Run on the Revision', function (): void {
    $agent = Agents::create();
    Incidents::grant($agent, Incidents::create(), Role::Agent);
    $run = Agents::openRun($agent);
    $api = Agents::api($agent)->inRun($run->id);

    $created = $api->idempotent('reg-1')->post(ENTITIES, Estate::body('DB-02', [Estate::host('db-02')]))->assertCreated();
    $api->get(ENTITIES.'/'.Json::string($created, 'id').'/revisions')->assertOk();

    expect(DB::table('entity_revisions')->where('record_id', Json::string($created, 'id'))->value('agent_run_id'))->toBe($run->id);
});

it('replays an Agent registration with the same Idempotency-Key instead of registering twice', function (): void {
    $agent = Agents::create();
    Incidents::grant($agent, Incidents::create(), Role::Agent);
    $api = Agents::api($agent)->inRun(Agents::openRun($agent)->id)->idempotent('same');

    $first = $api->post(ENTITIES, Estate::body('DB-02', [Estate::host('db-02')]))->assertCreated();
    $second = $api->post(ENTITIES, Estate::body('DB-02', [Estate::host('db-02')]))->assertCreated();

    expect($second->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and($second->json('id'))->toBe($first->json('id'))
        ->and(DB::table('entities')->count())->toBe(1);
});

it('gives 409 with the match when an identifier is active on another Entity in an overlapping window', function (): void {
    $investigator = Estate::person();
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Ip, '10.0.0.5', null, '2026-09-30T00:00:00Z'));

    $clash = Api::as($investigator)->post(ENTITIES, Estate::body('DB-02', [Estate::host('10.0.0.5', '2026-09-01T00:00:00Z', null, 'ip')]))->assertConflict();

    expect($clash->json('code'))->toBe('entity.identifier_clash')
        ->and($clash->json('matches.0.entity.id'))->toBe($web->id)
        ->and($clash->json('matches.0.existing.value'))->toBe('10.0.0.5')
        ->and($clash->json('matches.0.requested.valid_from'))->toBe('2026-09-01T00:00:00+00:00')
        ->and(DB::table('entities')->count())->toBe(1);
});

it('lets the same identifier belong to different Entities in windows that only touch', function (): void {
    $investigator = Estate::person();
    Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Ip, '10.0.0.5', null, '2026-09-30T00:00:00Z'));

    Api::as($investigator)->post(ENTITIES, Estate::body('DB-02', [Estate::host('10.0.0.5', '2026-09-30T00:00:00Z', null, 'ip')]))->assertCreated();
    Api::as($investigator)->post(ENTITIES, Estate::body('DB-09', [Estate::host('10.0.0.5', '2026-09-29T00:00:00Z', '2026-09-30T00:00:01Z', 'ip')]))->assertConflict();
});

it('refuses an overlapping identifier inside one request and a malformed one, per field', function (): void {
    $investigator = Estate::person();

    Api::as($investigator)->post(ENTITIES, Estate::body('X', [Estate::host('a', '2026-01-01T00:00:00Z'), Estate::host('A')]))
        ->assertUnprocessable()->assertJsonValidationErrors(['identifiers.1.value']);
    Api::as($investigator)->post(ENTITIES, Estate::body('X', [Estate::host('999.1.1.1', null, null, 'ip')]))
        ->assertUnprocessable()->assertJsonValidationErrors(['identifiers.0.value']);
    Api::as($investigator)->post(ENTITIES, Estate::body('X', [Estate::host('a', '2026-02-01T00:00:00Z', '2026-01-01T00:00:00Z')]))
        ->assertUnprocessable()->assertJsonValidationErrors(['identifiers.0.valid_to']);
    Api::as($investigator)->post(ENTITIES, Estate::body('X', []))->assertUnprocessable()->assertJsonValidationErrors(['identifiers']);
    Api::as($investigator)->post(ENTITIES, Estate::body('X', [Estate::host('a')], 'planet'))->assertUnprocessable()->assertJsonValidationErrors(['kind']);
});

it('resolves by namespace, value and time and never creates', function (): void {
    $investigator = Estate::person();
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Ip, '10.0.0.5', null, '2026-09-30T00:00:00Z'));
    $db = Estate::register('DB-02', Estate::identifier(IdentifierNamespace::Ip, '10.0.0.5', '2026-09-30T00:00:00Z'));
    $resolve = fn (string $at, string $value = '10.0.0.5') => Api::as($investigator)->get(ENTITIES."/resolve?namespace=ip&value={$value}&at={$at}");

    expect($resolve('2026-09-29T23:59:59Z')->assertOk()->json('id'))->toBe($web->id)
        ->and($resolve('2026-09-30T00:00:00Z')->assertOk()->json('id'))->toBe($db->id)
        ->and($resolve('2026-10-14T03:14:07Z')->json('reference'))->toBe($db->reference);

    $resolve('2026-10-14T00:00:00Z', '10.0.0.99')->assertNotFound()->assertJsonPath('code', 'entity.not_found');
    expect(DB::table('entities')->count())->toBe(2);
});

it('resolves a hostname whatever its case and defaults to now', function (): void {
    $investigator = Estate::person();
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));

    Api::as($investigator)->get(ENTITIES.'/resolve?namespace=hostname&value=WEB-03')->assertOk()->assertJsonPath('id', $web->id);
    Api::as($investigator)->get(ENTITIES.'/resolve?namespace=ip&value=nonsense')->assertUnprocessable()->assertJsonValidationErrors(['value']);
});

it('revises with a reason, keeps every Revision and moves the identifier index with the head', function (): void {
    $investigator = Estate::person();
    $created = Api::as($investigator)->post(ENTITIES, Estate::body('WEB-03', [Estate::host('web-03')]))->assertCreated();
    $id = Json::string($created, 'id');

    $revised = Api::as($investigator)->patch(ENTITIES."/{$id}", [
        ...Estate::body('WEB-03', [Estate::host('web-03', null, '2026-09-30T00:00:00Z'), Estate::host('web-03b')]),
        'based_on' => Json::string($created, 'revision_id'), 'reason' => 'Renamed in September',
    ])->assertOk();

    expect($revised->json('revision_number'))->toBe(2)
        ->and($revised->json('reason'))->toBe('Renamed in September')
        ->and(Json::rows(Api::as($investigator)->get(ENTITIES."/{$id}/revisions")->assertOk(), 'data'))->toHaveCount(2)
        ->and(Api::as($investigator)->get(ENTITIES."/{$id}/revisions")->json('data.0.number'))->toBe(2)
        ->and(Api::as($investigator)->get(ENTITIES.'/resolve?namespace=hostname&value=web-03b')->json('id'))->toBe($id)
        ->and(Api::as($investigator)->get(ENTITIES.'/resolve?namespace=hostname&value=web-03&at=2026-10-01T00:00:00Z')->status())->toBe(404);
});

it('gives 409 with the current Entity when the base Revision is stale, and needs a reason', function (): void {
    $investigator = Estate::person();
    $created = Api::as($investigator)->post(ENTITIES, Estate::body('WEB-03', [Estate::host('web-03')]))->assertCreated();
    $id = Json::string($created, 'id');
    $body = fn (string $name, string $basedOn, ?string $reason = 'why') => [...Estate::body($name, [Estate::host('web-03')]), 'based_on' => $basedOn, 'reason' => $reason];

    Api::as($investigator)->patch(ENTITIES."/{$id}", $body('second', Json::string($created, 'revision_id')))->assertOk();
    $stale = Api::as($investigator)->patch(ENTITIES."/{$id}", $body('third', Json::string($created, 'revision_id')))->assertConflict();

    expect($stale->json('code'))->toBe('version.stale')
        ->and($stale->json('current.name'))->toBe('second')
        ->and($stale->json('current.revision_number'))->toBe(2);
    Api::as($investigator)->patch(ENTITIES."/{$id}", $body('x', Json::string($stale, 'current.revision_id'), null))->assertUnprocessable()->assertJsonValidationErrors(['reason']);
});

it('refuses a revision that would take an identifier held by another Entity', function (): void {
    $investigator = Estate::person();
    Estate::register('DB-02', Estate::identifier(IdentifierNamespace::Hostname, 'db-02'));
    $created = Api::as($investigator)->post(ENTITIES, Estate::body('WEB-03', [Estate::host('web-03')]))->assertCreated();

    Api::as($investigator)->patch(ENTITIES.'/'.Json::string($created, 'id'), [
        ...Estate::body('WEB-03', [Estate::host('web-03'), Estate::host('db-02')]),
        'based_on' => Json::string($created, 'revision_id'), 'reason' => 'oops',
    ])->assertConflict()->assertJsonPath('code', 'entity.identifier_clash');
});

it('shows an Entity as recorded at an earlier time by reference or id', function (): void {
    Date::setTestNow('2026-12-10 09:00:00');
    $investigator = Estate::person();
    $created = Api::as($investigator)->post(ENTITIES, Estate::body('first', [Estate::host('web-03')]))->assertCreated();
    $reference = Json::string($created, 'reference');
    travel(2)->hours();
    Api::as($investigator)->patch(ENTITIES."/{$reference}", [...Estate::body('second', [Estate::host('web-03')]), 'based_on' => Json::string($created, 'revision_id'), 'reason' => 'rename'])->assertOk();

    expect(Api::as($investigator)->get(ENTITIES."/{$reference}")->json('name'))->toBe('second')
        ->and(Api::as($investigator)->get(ENTITIES."/{$reference}?as_of=2026-12-10T10:00:00Z")->json('name'))->toBe('first')
        ->and(Api::as($investigator)->get(ENTITIES."/{$reference}?as_of=2026-12-10T10:00:00Z")->json('revision_number'))->toBe(1);
    Api::as($investigator)->get(ENTITIES."/{$reference}?as_of=2026-12-10T08:00:00Z")->assertNotFound()->assertJsonPath('code', 'entity.not_yet_recorded');
    Api::as($investigator)->get(ENTITIES.'/ENT-9999')->assertNotFound();
});

it('lists Entities by reference with kind and text filters and a cursor', function (): void {
    $investigator = Estate::person();
    Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $investigator);
    Estate::register('DB-02', Estate::identifier(IdentifierNamespace::Hostname, 'db-02'), $investigator);
    Estate::register('Jane', Estate::identifier(IdentifierNamespace::Username, 'jdoe'), $investigator, EntityKind::Account);

    $all = Api::as($investigator)->get(ENTITIES.'?limit=2')->assertOk();

    expect(array_column(Json::rows($all, 'data'), 'name'))->toBe(['WEB-03', 'DB-02'])
        ->and(Json::rows(Api::as($investigator)->get(ENTITIES.'?cursor='.urlencode(Json::string($all, 'next_cursor')))->assertOk(), 'data'))->toHaveCount(1)
        ->and(array_column(Json::rows(Api::as($investigator)->get(ENTITIES.'?kind=account'), 'data'), 'name'))->toBe(['Jane'])
        ->and(array_column(Json::rows(Api::as($investigator)->get(ENTITIES.'?q=DB-0'), 'data'), 'name'))->toBe(['DB-02'])
        ->and(array_column(Json::rows(Api::as($investigator)->get(ENTITIES.'?q=jdoe'), 'data'), 'name'))->toBe(['Jane'])
        ->and(Json::rows(Api::as($investigator)->get(ENTITIES.'?q=%25'), 'data'))->toBe([]);
});

it('gates each route on its Capability, 403 before validation', function (): void {
    $incident = Incidents::create();
    $reviewer = Incidents::holding(Role::Reviewer, $incident);
    $agent = Incidents::holding(Role::Agent, $incident);
    $stakeholder = Incidents::holding(Role::ReadOnlyStakeholder, $incident);
    $entity = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));

    Api::as($stakeholder)->get(ENTITIES)->assertForbidden();
    Api::as($stakeholder)->get(ENTITIES.'/resolve')->assertForbidden();
    Api::as($stakeholder)->get(ENTITIES."/{$entity->id}")->assertForbidden();
    Api::as($reviewer)->get(ENTITIES)->assertOk();
    Api::as($reviewer)->post(ENTITIES, [])->assertForbidden();
    Api::as($reviewer)->post(ENTITIES.'/bulk', [])->assertForbidden();
    Api::as($reviewer)->patch(ENTITIES."/{$entity->id}", [])->assertForbidden();
    Api::as(Estate::person())->post(ENTITIES, [])->assertUnprocessable();
    Api::as(Principal_withoutGrant())->get(ENTITIES)->assertForbidden();
    Api::as(Principal::factory()->admin()->create())->get(ENTITIES)->assertForbidden();
    expect($agent->id)->not->toBeEmpty();
});

function Principal_withoutGrant(): Principal
{
    return Principal::factory()->create();
}

it('lets an Agent register but not revise', function (): void {
    $agent = Agents::create();
    Incidents::grant($agent, Incidents::create(), Role::Agent);
    $entity = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));
    $api = Agents::api($agent)->inRun(Agents::openRun($agent)->id);

    $api->idempotent('k1')->patch(ENTITIES."/{$entity->id}", [])->assertForbidden();
    $api->idempotent('k2')->post(ENTITIES, Estate::body('DB-02', [Estate::host('db-02')]))->assertCreated();
});

it('requires an open Run for an Agent write and an Idempotency-Key', function (): void {
    $agent = Agents::create();
    Incidents::grant($agent, Incidents::create(), Role::Agent);

    Agents::api($agent)->idempotent('k')->post(ENTITIES, Estate::body('DB-02', [Estate::host('db-02')]))->assertUnprocessable()->assertJsonPath('code', 'run.required');
    Agents::api($agent)->inRun(Agents::openRun($agent)->id)->post(ENTITIES, Estate::body('DB-02', [Estate::host('db-02')]))->assertStatus(422)->assertJsonPath('code', 'idempotency.required');
});
