<?php

declare(strict_types=1);

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceObject;
use App\Evidence\EvidenceState;
use App\Evidence\VerifyEvidence;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use App\Support\Scalar;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Evidence;
use Tests\Support\FakeObjectStore;
use Tests\Support\Incidents;
use Tests\Support\Json;

function intakeStore(): FakeObjectStore
{
    config(['evidence.part_size' => 10, 'evidence.import_buckets' => ['dropbox']]);
    Queue::fake();

    return FakeObjectStore::install();
}

function investigatorOn(Incident $incident): Api
{
    return Api::as(Incidents::holding(Role::Investigator, $incident));
}

it('registers an Item and returns presigned multipart URLs to staging', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = str_repeat('a', 25);

    $response = $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body($bytes))->assertCreated();

    expect($response->json('item.reference'))->toMatch('/^EVD-\d+$/')
        ->and($response->json('item.state'))->toBe('uploading')
        ->and($response->json('item.claimed_sha256'))->toBe(hash('sha256', $bytes))
        ->and($response->json('item.collector'))->toBe('priya')
        ->and($response->json('upload.part_count'))->toBe(3)
        ->and(array_column(Json::rows($response, 'upload.parts'), 'size'))->toBe([10, 10, 5]);
    $item = EvidenceItem::query()->firstOrFail();
    expect($response->json('upload.parts.0.url'))->toContain("staging/{$item->id}")->toContain('partNumber=1');
});

it('verifies staged bytes, stores them by digest and deletes staging', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = str_repeat('log line', 5);

    $uploaded = Evidence::upload($api, $store, $incident, $bytes);
    expect($uploaded->state)->toBe(EvidenceState::Verifying);
    Queue::assertPushed(VerifyEvidence::class);

    $item = Evidence::verify($uploaded);
    $digest = hash('sha256', $bytes);

    expect($item->state)->toBe(EvidenceState::Stored)
        ->and($item->object?->sha256)->toBe($digest)
        ->and($store->buckets['imladris']["originals/sha256/{$digest}"])->toBe($bytes)
        ->and($store->has("staging/{$item->id}"))->toBeFalse();
    $shown = $api->get("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}")->assertOk();
    expect($shown->json('stored_sha256'))->toBe($digest)->and($shown->json('stored_size'))->toBe(strlen($bytes));
});

it('fails the Item on a digest mismatch, keeping staging and both digests', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = 'what was really uploaded';

    $item = Evidence::verify(Evidence::upload($api, $store, $incident, $bytes, ['sha256' => hash('sha256', 'something else')]));

    expect($item->state)->toBe(EvidenceState::Failed)
        ->and($item->claimed_sha256)->toBe(hash('sha256', 'something else'))
        ->and($item->actual_sha256)->toBe(hash('sha256', $bytes))
        ->and($item->evidence_object_id)->toBeNull()
        ->and($store->has("staging/{$item->id}"))->toBeTrue()
        ->and(EvidenceObject::query()->count())->toBe(0);
    $shown = $api->get("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}")->assertOk();
    expect($shown->json('state'))->toBe('failed')->and($shown->json('failure'))->toContain('do not match')->and($shown->json('found_sha256'))->toBe(hash('sha256', $bytes));
});

it('fails the Item when the size claim is wrong', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $registered = $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('abcdef', size: 4))->assertCreated();
    $item = EvidenceItem::query()->firstOrFail();
    $store->putPart((string) $item->upload_id, 1, 'abcd');
    $api->post("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}/complete")->assertOk();

    expect(Evidence::verify(Json::string($registered, 'item.id'))->state)->toBe(EvidenceState::Failed);
});

it('shares one Evidence Object between Items with identical bytes and keeps their provenance apart', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = 'identical bytes from two backups';

    $first = Evidence::verify(Evidence::upload($api, $store, $incident, $bytes, ['source' => 'web-03', 'original_path' => '/a']));
    $second = Evidence::verify(Evidence::upload($api, $store, $incident, $bytes, ['source' => 'backup-9', 'original_path' => '/b']));

    expect(EvidenceObject::query()->count())->toBe(1)
        ->and($second->evidence_object_id)->toBe($first->evidence_object_id)
        ->and([$first->source, $second->source])->toBe(['web-03', 'backup-9'])
        ->and([$first->original_path, $second->original_path])->toBe(['/a', '/b'])
        ->and(array_count_values($store->writes)['originals/sha256/'.hash('sha256', $bytes)])->toBe(1);
    $shown = $api->get("/api/v1/incidents/{$incident->reference}/evidence/{$second->reference}")->assertOk();
    expect($shown->json('shared_with'))->toBe([$first->reference]);
});

it('registers an object already in an allowed bucket by URI, verifying and copying it', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = 'already in s3';
    $store->put('case/web03.log', $bytes, 'dropbox');

    $registered = $api->post("/api/v1/incidents/{$incident->reference}/evidence/by-uri", [...Evidence::body($bytes), 'uri' => 's3://dropbox/case/web03.log'])->assertCreated();
    expect($registered->json('state'))->toBe('verifying')->and($registered->json('source_uri'))->toBe('s3://dropbox/case/web03.log');
    Queue::assertPushed(VerifyEvidence::class);

    $item = Evidence::verify(Json::string($registered, 'id'));
    expect($item->state)->toBe(EvidenceState::Stored)
        ->and($store->buckets['imladris']['originals/sha256/'.hash('sha256', $bytes)])->toBe($bytes)
        ->and($store->has("staging/{$item->id}"))->toBeFalse()
        ->and($store->buckets['dropbox']['case/web03.log'])->toBe($bytes);
});

it('fails a URI registration whose object differs from the claim', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $store->put('x.log', 'actual', 'dropbox');

    $registered = $api->post("/api/v1/incidents/{$incident->reference}/evidence/by-uri", [...Evidence::body('claimed'), 'uri' => 's3://dropbox/x.log'])->assertCreated();
    $item = Evidence::verify(Json::string($registered, 'id'));

    expect($item->state)->toBe(EvidenceState::Failed)->and($item->actual_sha256)->toBe(hash('sha256', 'actual'))
        ->and($store->has("staging/{$item->id}"))->toBeTrue();
});

it('refuses URIs outside the allowed buckets, under the reserved prefixes, malformed or pointing at nothing', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $store->put('secret', 'x', 'other-bucket');
    $store->put('originals/sha256/abc', 'x');
    config(['evidence.import_buckets' => ['dropbox', 'imladris']]);
    $path = "/api/v1/incidents/{$incident->reference}/evidence/by-uri";

    $api->post($path, [...Evidence::body('x'), 'uri' => 's3://other-bucket/secret'])->assertUnprocessable()->assertJsonPath('code', 'evidence.uri_not_allowed');
    $api->post($path, [...Evidence::body('x'), 'uri' => 's3://imladris/originals/sha256/abc'])->assertUnprocessable()->assertJsonPath('code', 'evidence.uri_not_allowed');
    $api->post($path, [...Evidence::body('x'), 'uri' => 's3://dropbox/missing'])->assertUnprocessable()->assertJsonPath('code', 'evidence.source_missing');
    $api->post($path, [...Evidence::body('x'), 'uri' => 'https://dropbox/x'])->assertUnprocessable()->assertJsonValidationErrors('uri');
    expect(EvidenceItem::query()->count())->toBe(0);
});

it('converges when the job runs twice, or again after a crash at any step', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = 'crash me';
    $digest = hash('sha256', $bytes);

    $id = Evidence::upload($api, $store, $incident, $bytes)->id;
    // Crashed after copying into originals, before linking the Item.
    $store->put("originals/sha256/{$digest}", $bytes);
    $item = Evidence::verify($id);
    $again = Evidence::verify($id);

    expect($item->state)->toBe(EvidenceState::Stored)->and($again->state)->toBe(EvidenceState::Stored)
        ->and(EvidenceObject::query()->count())->toBe(1)
        ->and($store->writes)->not->toContain('originals/sha256/'.$digest.'-x');
    // Crashed after linking, before deleting staging.
    $store->put("staging/{$id}", $bytes);
    Evidence::verify($id);
    expect($store->has("staging/{$id}"))->toBeFalse()
        ->and(array_count_values($store->writes)["originals/sha256/{$digest}"])->toBe(1);
});

it('never overwrites originals holding other bytes', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $store->put('originals/sha256/'.hash('sha256', 'real'), 'tampered, and longer');
    $id = Evidence::upload($api, $store, $incident, 'real')->id;

    expect(fn () => Evidence::verify($id))->toThrow(LogicException::class)
        ->and($store->buckets['imladris']['originals/sha256/'.hash('sha256', 'real')])->toBe('tampered, and longer')
        ->and(EvidenceItem::query()->findOrFail($id)->state)->toBe(EvidenceState::Verifying);
});

it('marks an Item failed when the job gives up', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $id = Evidence::upload($api, $store, $incident, 'abc')->id;

    new VerifyEvidence($id)->failed(new RuntimeException('S3 is down'));

    $item = EvidenceItem::query()->findOrFail($id);
    expect($item->state)->toBe(EvidenceState::Failed)->and($item->failure)->toContain('S3 is down')->and($store->has("staging/{$id}"))->toBeTrue();
});

it('resumes an interrupted upload with URLs for the missing parts only', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = str_repeat('b', 25);
    $registered = $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body($bytes))->assertCreated();
    $item = EvidenceItem::query()->firstOrFail();
    $base = "/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}";
    $store->putPart((string) $item->upload_id, 1, substr($bytes, 0, 10));
    $store->putPart((string) $item->upload_id, 3, 'sh');

    $api->post("{$base}/complete")->assertUnprocessable()->assertJsonPath('code', 'evidence.upload_incomplete');
    $resumed = $api->get("{$base}/upload")->assertOk();
    expect($resumed->json('uploaded_count'))->toBe(1)->and(array_column(Json::rows($resumed, 'parts'), 'number'))->toBe([2, 3]);

    $store->putPart((string) $item->upload_id, 2, substr($bytes, 10, 10));
    $store->putPart((string) $item->upload_id, 3, substr($bytes, 20));
    $api->post("{$base}/complete")->assertOk()->assertJsonPath('state', 'verifying');
    expect($registered->json('upload.part_count'))->toBe(3)
        ->and(Evidence::verify($item->id)->state)->toBe(EvidenceState::Stored);
});

it('completes idempotently: a second call re-queues verification and a finished Item is left alone', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $done = Evidence::upload($api, $store, $incident, 'twice');
    $base = "/api/v1/incidents/{$incident->reference}/evidence/{$done->reference}";

    $api->post("{$base}/complete")->assertOk()->assertJsonPath('state', 'verifying');
    Queue::assertPushed(VerifyEvidence::class, 2);
    Evidence::verify($done);
    $api->post("{$base}/complete")->assertOk()->assertJsonPath('state', 'stored');
    $api->get("{$base}/upload")->assertStatus(409)->assertJsonPath('code', 'evidence.not_uploading');
});

it('recovers when the store closed the upload but the Item never moved on', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $bytes = 'closed already';
    $registered = $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body($bytes))->assertCreated();
    $item = EvidenceItem::query()->firstOrFail();
    $store->putPart((string) $item->upload_id, 1, $bytes);
    $store->completeMultipart("staging/{$item->id}", (string) $item->upload_id, $store->listParts("staging/{$item->id}", (string) $item->upload_id) ?? []);

    $api->post("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}/complete")->assertOk()->assertJsonPath('state', 'verifying');
    expect($registered->json('item.state'))->toBe('uploading');
});

it('replays a registration sent twice with the same Idempotency-Key', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident))->idempotent('reg-1');

    $first = $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('once'))->assertCreated();
    $second = $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('once'))->assertCreated();

    expect($second->json('item.id'))->toBe($first->json('item.id'))->and(EvidenceItem::query()->count())->toBe(1);
});

it('gates registration on evidence.register and reading on evidence.read, per Incident', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $other = Incidents::create();
    $investigator = investigatorOn($incident);
    $item = EvidenceItem::query()->findOrFail(Json::string($investigator->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('x')), 'item.id'));
    $reader = Api::as(Incidents::holding(Role::Reviewer, $incident));
    $stakeholder = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));
    $path = "/api/v1/incidents/{$incident->reference}/evidence";

    $reader->get($path)->assertOk()->assertJsonPath('data.0.reference', $item->reference);
    $reader->post($path, Evidence::body('y'))->assertForbidden();
    $reader->post("{$path}/{$item->reference}/complete")->assertForbidden();
    $stakeholder->get($path)->assertOk()->assertJsonCount(0, 'data');
    $stakeholder->get("{$path}/{$item->reference}")->assertNotFound();
    Api::as(Incidents::holding(Role::BlueTeamOperator, $incident))->get($path)->assertOk()->assertJsonCount(1, 'data');
    Api::as(Principal::factory()->admin()->create())->get($path)->assertForbidden();
    Api::as(Incidents::holding(Role::Investigator, $other))->get("/api/v1/incidents/{$other->reference}/evidence/{$item->reference}")->assertNotFound();
    Api::as(Incidents::holding(Role::Investigator, $other))->get($path)->assertForbidden();
});

it('keeps provenance and bytes immutable in the database', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $item = Evidence::verify(Evidence::upload($api, $store, $incident, 'fixed'));

    expect(fn () => DB::table('evidence_items')->where('id', $item->id)->update(['collector' => 'someone else']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('evidence_items')->where('id', $item->id)->update(['claimed_sha256' => str_repeat('0', 64)]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('evidence_items')->where('id', $item->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('evidence_objects')->update(['size' => 1]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('evidence_objects')->delete())->toThrow(QueryException::class);
});

it('validates registration bodies', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $path = "/api/v1/incidents/{$incident->reference}/evidence";

    $api->post($path, [...Evidence::body('x'), 'sha256' => 'abc'])->assertJsonValidationErrors('sha256');
    $api->post($path, [...Evidence::body('x'), 'size' => 0])->assertJsonValidationErrors('size');
    $api->post($path, [...Evidence::body('x'), 'acquired_at' => 'yesterday-ish'])->assertJsonValidationErrors('acquired_at');
    $api->post($path, [...Evidence::body('x'), 'sha256' => strtoupper(hash('sha256', 'x'))])->assertCreated()->assertJsonPath('item.claimed_sha256', hash('sha256', 'x'));
});

it('audits every Evidence Item and Object change: who registered, who completed, the job verifying', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $person = Incidents::holding(Role::Investigator, $incident);
    $item = Evidence::upload(Api::as($person), $store, $incident, 'audited');
    Evidence::verify($item);

    $rows = DB::table('audit_log')->where('entity_type', 'evidence_items')->where('entity_id', $item->id)->orderBy('sequence')->get();
    $states = $rows->map(static fn (stdClass $row): string => Json::state($row->after));

    expect($rows->pluck('action')->all())->toBe(['created', 'updated', 'updated', 'updated'])
        ->and($states->all())->toBe(['registered', 'uploading', 'verifying', 'stored'])
        ->and($rows->pluck('author_id')->all())->toBe([$person->id, $person->id, $person->id, null])
        ->and(DB::table('audit_log')->where('entity_type', 'evidence_objects')->where('action', 'created')->whereNull('author_id')->count())->toBe(1);
});

it('audits a failed verification with the system as author', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $item = Evidence::verify(Evidence::upload(investigatorOn($incident), $store, $incident, 'bad', ['sha256' => str_repeat('1', 64)]));

    $last = DB::table('audit_log')->where('entity_id', $item->id)->orderByDesc('sequence')->first();
    expect($last?->author_id)->toBeNull()->and(Json::state($last?->after))->toBe('failed');
});

it('queues verification again only for Items stuck verifying past the timeout', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $stalled = Evidence::upload(investigatorOn($incident), $store, $incident, 'stalled');
    $recent = Evidence::upload(investigatorOn($incident), $store, $incident, 'recent');
    $done = Evidence::verify(Evidence::upload(investigatorOn($incident), $store, $incident, 'done'));
    Date::setTestNow(now()->addMinutes(61));
    $recent->forceFill(['updated_at' => now()])->saveQuietly();
    Queue::fake();

    expect(Artisan::call('evidence:requeue-stalled'))->toBe(0);

    Queue::assertPushed(VerifyEvidence::class, 1);
    Queue::assertPushed(VerifyEvidence::class, static fn (VerifyEvidence $job): bool => $job->itemId === $stalled->id);
    expect($done->state)->toBe(EvidenceState::Stored);
    Date::setTestNow();
});

it('lets an Agent in an open Run register, upload and complete Evidence with Idempotency-Keys', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);
    $api = Agents::api($agent)->inRun($run->id);
    $base = "/api/v1/incidents/{$incident->reference}/evidence";

    $api->post($base, Evidence::body('agent bytes'))->assertUnprocessable()->assertJsonPath('code', 'idempotency.required');
    $registered = $api->idempotent('reg-agent')->post($base, Evidence::body('agent bytes'))->assertCreated();
    expect($registered->json('item.agent_run_id'))->toBe($run->id);
    $item = EvidenceItem::query()->findOrFail(Json::string($registered, 'item.id'));
    foreach (Json::rows($registered, 'upload.parts') as $part) {
        $number = Scalar::int($part['number']);
        $store->putPart((string) $item->upload_id, $number, substr('agent bytes', ($number - 1) * 10, Scalar::int($part['size'])));
    }
    $api->idempotent('done-agent')->post("{$base}/{$item->reference}/complete")->assertOk()->assertJsonPath('state', 'verifying');

    expect(Evidence::verify($item)->state)->toBe(EvidenceState::Stored)
        ->and($item->registered_by)->toBe($agent->id)
        ->and($item->agent_run_id)->toBe($run->id);
    Agents::api($agent)->idempotent('no-run')->post($base, Evidence::body('x'))->assertUnprocessable()->assertJsonPath('code', 'run.required');
});

it('expires uploads nobody finished and frees their parts, leaving fresh and verifying Items alone', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    $abandoned = Scalar::string($api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('abandoned bytes'))->json('item.id'));
    $abandoned = EvidenceItem::query()->findOrFail($abandoned);
    $store->putPart((string) $abandoned->upload_id, 1, 'abandon');
    $verifying = Evidence::upload($api, $store, $incident, 'verifying');
    $fresh = EvidenceItem::query()->findOrFail(Scalar::string($api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('fresh'))->json('item.id')));
    Date::setTestNow(now()->addDays(8));
    $fresh->forceFill(['updated_at' => now()])->saveQuietly();

    expect(Artisan::call('evidence:expire-uploads'))->toBe(0);

    expect($abandoned->refresh()->state)->toBe(EvidenceState::Failed)
        ->and($abandoned->failure)->toContain('abandoned')
        ->and($store->listParts('staging/'.$abandoned->id, (string) $abandoned->upload_id))->toBeNull()
        ->and($fresh->refresh()->state)->not->toBe(EvidenceState::Failed)
        ->and($verifying->refresh()->state)->toBe(EvidenceState::Verifying);

    $before = DB::table('audit_log')->count();
    expect(Artisan::call('evidence:expire-uploads'))->toBe(0)
        ->and(DB::table('audit_log')->count())->toBe($before);
    Date::setTestNow();
});

it('aborts multipart uploads that no Item names once they are old enough, and leaves young ones', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $kept = Evidence::upload(investigatorOn($incident), $store, $incident, 'kept');
    $orphan = $store->initiateMultipart('staging/'.Str::uuid7());
    Date::setTestNow(now()->addMinutes(30));
    $young = $store->initiateMultipart('staging/'.Str::uuid7());
    Date::setTestNow(now()->addMinutes(40));

    expect(Artisan::call('evidence:expire-uploads'))->toBe(0);

    $open = $store->openUploadIds();
    expect(in_array($young, $open, true))->toBeTrue()
        ->and(in_array($orphan, $open, true))->toBeFalse()
        ->and($kept->refresh()->state)->toBe(EvidenceState::Verifying);
    Date::setTestNow();
});

it('does not leave a multipart upload behind when the Item row cannot be written', function (): void {
    $store = intakeStore();
    $incident = Incidents::create();
    $api = investigatorOn($incident);
    EvidenceItem::creating(static fn () => throw new RuntimeException('database went away'));

    $api->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('doomed'))->assertServerError();

    expect($store->openUploadIds())->toBe([]);
    app('events')->forget('eloquent.creating: '.EvidenceItem::class);
});
