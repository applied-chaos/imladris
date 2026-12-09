<?php

declare(strict_types=1);

use App\Entities\Entity;
use App\Entities\EntityRevision;
use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;

/** @return array<string, mixed> */
function mergeBody(Entity $into, Entity $source, string $reason = 'Same machine'): array
{
    return ['into' => $into->reference, 'based_on' => $source->current_revision_id, 'reason' => $reason];
}

function mergeTestHost(string $name, string $host): Entity
{
    return Estate::register($name, Estate::identifier(IdentifierNamespace::Hostname, $host));
}

it('merges B into A with a rationale, so B resolves to A, audited and with B history kept', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('DB-02', 'db02');
    $b = Estate::register('DB-02 (cloud)', Estate::identifier(IdentifierNamespace::AwsInstanceId, 'i-0abc'));

    $merged = Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b))->assertOk();

    expect($merged->json('merged_into'))->toBe($a->reference)
        ->and($merged->json('revision_number'))->toBe(2)
        ->and($merged->json('reason'))->toBe('Same machine')
        ->and(Api::as($priya)->get('/api/v1/entities/resolve?namespace=aws_instance_id&value=i-0abc')->assertOk()->json('id'))->toBe($a->id)
        ->and(Api::as($priya)->get("/api/v1/entities/{$b->reference}")->json('merged_into'))->toBe($a->reference)
        ->and(Api::as($priya)->get("/api/v1/entities/{$a->reference}")->json('merged_into'))->toBeNull()
        ->and(DB::table('entity_revisions')->where('record_id', $b->id)->count())->toBe(2)
        ->and(DB::table('audit_log')->where('entity_type', 'entities')->where('entity_id', $b->id)->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'updated']);
});

it('collapses chains so every redirect is one hop', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('A', 'a');
    $b = mergeTestHost('B', 'b');
    $c = mergeTestHost('C', 'c');

    Api::as($priya)->post("/api/v1/entities/{$c->reference}/merge", mergeBody($b, $c))->assertOk();
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b->refresh()))->assertOk();

    $cPayload = EntityRevision::query()->findOrFail($c->refresh()->current_revision_id)->typed();
    expect($cPayload->mergedInto)->toBe($a->id)
        ->and(DB::table('entity_revisions')->where('record_id', $c->id)->count())->toBe(3)
        ->and(Api::as($priya)->get('/api/v1/entities/resolve?namespace=hostname&value=c')->json('id'))->toBe($a->id);
});

it('treats merging again into the same Entity as done, with no new Revision', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('A', 'a');
    $b = mergeTestHost('B', 'b');
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b))->assertOk();

    $again = Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b))->assertOk();

    expect($again->json('revision_number'))->toBe(2)
        ->and(DB::table('entity_revisions')->where('record_id', $b->id)->count())->toBe(2);
});

it('refuses a merge into itself, into a merged Entity, or of an Entity merged elsewhere', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('A', 'a');
    $b = mergeTestHost('B', 'b');
    $c = mergeTestHost('C', 'c');
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b))->assertOk();

    Api::as($priya)->post("/api/v1/entities/{$a->reference}/merge", mergeBody($a, $a))->assertUnprocessable()->assertJsonValidationErrors(['into']);
    Api::as($priya)->post("/api/v1/entities/{$c->reference}/merge", mergeBody($b, $c))->assertConflict()->assertJsonPath('code', 'entity.merge_target_merged');
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($c, $b->refresh()))->assertConflict()->assertJsonPath('code', 'entity.already_merged');
    Api::as($priya)->post("/api/v1/entities/{$a->reference}/merge", ['into' => 'ENT-9999', 'based_on' => $a->current_revision_id, 'reason' => 'x'])->assertUnprocessable()->assertJsonValidationErrors(['into']);
});

it('needs a reason and a current based_on, and Investigator access, to merge', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('A', 'a');
    $b = mergeTestHost('B', 'b');

    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", [...mergeBody($a, $b), 'reason' => ''])->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", [...mergeBody($a, $b), 'based_on' => $a->current_revision_id])->assertConflict()->assertJsonPath('code', 'version.stale');
    Api::as(Estate::person(Role::Reviewer))->post("/api/v1/entities/{$b->reference}/merge", [])->assertForbidden();

    $agent = Agents::create();
    Incidents::grant($agent, Incidents::create(), Role::Agent);
    Agents::api($agent)->inRun(Agents::openRun($agent)->id)->idempotent('m')->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b))->assertForbidden();
    expect(DB::table('entity_revisions')->where('record_id', $b->id)->count())->toBe(1);
});

it('refuses to revise a merged Entity', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('A', 'a');
    $b = mergeTestHost('B', 'b');
    $merged = Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b))->assertOk();

    Api::as($priya)->patch("/api/v1/entities/{$b->reference}", [
        ...Estate::body('B', [Estate::host('b')]), 'based_on' => Json::string($merged, 'revision_id'), 'reason' => 'edit',
    ])->assertConflict()->assertJsonPath('code', 'entity.merged');
});

it('splits an Entity by moving identifiers by Revision, with a rationale, audited', function (): void {
    $priya = Estate::person();
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'));
    $both = Api::as($priya)->patch("/api/v1/entities/{$web->reference}", [
        ...Estate::body('WEB-03', [Estate::host('web-03'), Estate::host('10.0.0.5', null, null, 'ip')]),
        'based_on' => $web->current_revision_id, 'reason' => 'Add address',
    ])->assertOk();

    $split = Api::as($priya)->post("/api/v1/entities/{$web->reference}/split", [
        'kind' => 'server', 'name' => 'DB-02', 'identifiers' => [Estate::host('10.0.0.5', null, null, 'ip')],
        'based_on' => Json::string($both, 'revision_id'), 'reason' => 'The address moved to a different machine',
    ])->assertCreated();

    $created = Json::string($split, 'created.id');
    expect($split->json('source.revision_number'))->toBe(3)
        ->and(array_column(Json::rows($split, 'source.identifiers'), 'value'))->toBe(['web-03'])
        ->and($split->json('created.name'))->toBe('DB-02')
        ->and($split->json('created.revision_number'))->toBe(1)
        ->and($split->json('created.reason'))->toBe('The address moved to a different machine')
        ->and(Api::as($priya)->get('/api/v1/entities/resolve?namespace=ip&value=10.0.0.5')->json('id'))->toBe($created)
        ->and(DB::table('audit_log')->where('entity_type', 'entities')->where('entity_id', $web->id)->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'updated', 'updated'])
        ->and(DB::table('audit_log')->where('entity_type', 'entities')->where('entity_id', $created)->pluck('action')->all())->toBe(['created']);
});

it('refuses a split that moves an identifier the Entity does not hold, or all of them, or lacks a reason', function (): void {
    $priya = Estate::person();
    $web = mergeTestHost('WEB-03', 'web-03');
    $split = fn (array $identifiers, string $reason = 'why') => Api::as($priya)->post("/api/v1/entities/{$web->reference}/split", [
        'kind' => 'server', 'name' => 'DB-02', 'identifiers' => $identifiers, 'based_on' => $web->current_revision_id, 'reason' => $reason,
    ]);

    $split([Estate::host('nope')])->assertUnprocessable()->assertJsonValidationErrors(['identifiers.0.value']);
    $split([Estate::host('web-03')])->assertUnprocessable()->assertJsonValidationErrors(['identifiers']);
    $split([Estate::host('web-03')], '')->assertUnprocessable()->assertJsonValidationErrors(['reason']);
    expect(DB::table('entities')->count())->toBe(1);
});

it('undoes a wrong merge by splitting the merged Entity: it is live again, with what was redirected through it', function (): void {
    $priya = Estate::person();
    $a = mergeTestHost('A', 'a');
    $b = mergeTestHost('B', 'b');
    $c = mergeTestHost('C', 'c');
    Api::as($priya)->post("/api/v1/entities/{$c->reference}/merge", mergeBody($b, $c))->assertOk();
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/merge", mergeBody($a, $b->refresh()))->assertOk();

    $undone = Api::as($priya)->post("/api/v1/entities/{$b->reference}/split", ['based_on' => $b->refresh()->current_revision_id, 'reason' => 'Different hosts after all'])->assertCreated();

    expect($undone->json('created.reference'))->toBe($b->reference)
        ->and($undone->json('created.merged_into'))->toBeNull()
        ->and($undone->json('created.reason'))->toBe('Different hosts after all')
        ->and($undone->json('source.reference'))->toBe($a->reference)
        ->and(Api::as($priya)->get('/api/v1/entities/resolve?namespace=hostname&value=b')->json('id'))->toBe($b->id)
        ->and(Api::as($priya)->get('/api/v1/entities/resolve?namespace=hostname&value=c')->json('id'))->toBe($b->id)
        ->and(Api::as($priya)->get('/api/v1/entities/resolve?namespace=hostname&value=a')->json('id'))->toBe($a->id)
        ->and(DB::table('entity_revisions')->where('record_id', $b->id)->count())->toBe(3);
    Api::as($priya)->post("/api/v1/entities/{$b->reference}/split", ['based_on' => $b->refresh()->current_revision_id, 'reason' => 'again'])->assertUnprocessable();
});

it('gates split on Investigator access', function (): void {
    $a = mergeTestHost('A', 'a');
    Api::as(Estate::person(Role::Reviewer))->post("/api/v1/entities/{$a->reference}/split", [])->assertForbidden();
});
