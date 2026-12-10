<?php

declare(strict_types=1);

use App\Agents\AgentRun;
use App\Entities\Entities;
use App\Entities\EntityPayload;
use App\Entities\EntityRevision;
use App\Entities\IdentifierNamespace;
use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Incidents\IncidentOwnership;
use App\Incidents\Role;
use App\Models\Principal;
use App\Observations\Observation;
use App\Purges\Purge;
use App\Purges\PurgedSupport;
use App\Purges\RunPurge;
use App\Purges\Tombstone;
use App\Revisions\RevisionContext;
use App\Support\Scalar;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Estate;
use Tests\Support\Evidence;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Purged;
use Tests\Support\Reviewed;
use Tests\Support\Vulnerable;

beforeEach(function (): void {
    Reviewed::at('09:00');
});

function purger(): Principal
{
    return Principal::factory()->admin()->create();
}

/** @return list<array<string, mixed>> */
function auditRows(string $type, string $id): array
{
    /** @var list<array<string, mixed>> $rows */
    $rows = array_values(array_map(static fn (object $row): array => get_object_vars($row), DB::table('audit_log')->where('entity_type', $type)->where('entity_id', $id)->orderBy('sequence')->get()->all()));

    return $rows;
}

function objectKey(EvidenceItem $item): string
{
    return Scalar::string(DB::table('evidence_objects')->where('id', $item->evidence_object_id)->value('key'));
}

it('purges an Evidence Item: bytes in every version, descriptive text, tombstone, and what rested only on it', function (): void {
    $world = Purged::world();
    $admin = purger();
    $originalKey = objectKey($world->item);
    $derivedKey = objectKey($world->derived);
    $store = Purged::store();
    expect($store->has($originalKey))->toBeTrue()->and($store->has($derivedKey))->toBeTrue()->and($originalKey)->toStartWith('originals/')->and($derivedKey)->toStartWith('derived/');

    Reviewed::at('10:00');
    $id = Purged::purge($admin, $world->item->reference);

    expect($store->has($originalKey))->toBeFalse()->and($store->has($derivedKey))->toBeFalse()
        ->and($store->wiped)->toContain($originalKey, $derivedKey)
        ->and(DB::table('evidence_objects')->whereIn('sha256', [$world->item->claimed_sha256, $world->derived->claimed_sha256])->count())->toBe(0)
        ->and(DB::table('evidence_objects')->count())->toBe(1);

    $item = EvidenceItem::query()->findOrFail($world->item->id);
    expect($item->state)->toBe(EvidenceState::Purged)
        ->and([$item->source, $item->original_path, $item->collector, $item->source_uri, $item->evidence_object_id])->toBe(['', '', '', null, null])
        ->and($item->claimed_sha256)->toBe(hash('sha256', "image bytes\nsecond line\n"))
        ->and(EvidenceItem::query()->findOrFail($world->derived->id)->state)->toBe(EvidenceState::Purged);

    $tombstone = Tombstone::query()->where('record_id', $world->item->id)->firstOrFail();
    expect($tombstone->reference)->toBe($world->item->reference)->and($tombstone->digest)->toBe(hash('sha256', "image bytes\nsecond line\n"))
        ->and($tombstone->reason)->toBe('Out of scope: personal data, legal ref 2026-114')->and($tombstone->purged_by)->toBe(Purge::query()->findOrFail($id)->requested_by)
        ->and(Tombstone::query()->where('purge_id', $id)->where('record_type', 'observation')->count())->toBe(2)
        ->and(Tombstone::query()->where('purge_id', $id)->count())->toBe(4);

    $observation = Observation::query()->findOrFail($world->observation->id);
    expect($observation->purged_at)->not->toBeNull()->and([$observation->summary, $observation->event, $observation->source_fields])->toBe([null, null, '{}'])
        ->and($observation->fingerprint)->toBe($world->observation->fingerprint)
        ->and(DB::table('observation_entities')->where('observation_id', $observation->id)->count())->toBe(0)
        ->and($world->otherObservation->refresh()->purged_at)->toBeNull();

    $shown = Api::as($world->investigator)->get(Asserted::path($world->incident, "/{$world->assertion}"))->assertOk();
    expect($shown->json('review_status'))->toBe('stale')
        ->and(collect(Json::rows($shown, 'support_changes'))->firstWhere('kind', 'purge'))->toMatchArray(['reference' => $world->observation->reference, 'after_review' => true, 'detail' => 'Support purged: Out of scope: personal data, legal ref 2026-114']);
    expect(Json::rows(Api::as($world->investigator)->get(Observed::path($world->incident, '/'.$world->observation->reference))->assertOk(), 'evidence'))->not->toBe([]);
    Api::as($world->investigator)->get(Observed::path($world->incident, '/'.$world->observation->reference))->assertJsonPath('purged', true)->assertJsonPath('summary', null);
});

it('answers 410 for the bytes of a purged Evidence Item and still lists the tombstone', function (): void {
    $world = Purged::world();
    Purged::purge(purger(), $world->item->reference);
    $api = Api::as($world->investigator);

    $api->get("/api/v1/incidents/{$world->incident->reference}/evidence/{$world->item->reference}/content?bytes=0-9")->assertStatus(410)->assertJsonPath('code', 'evidence.purged');
    $shown = $api->get("/api/v1/incidents/{$world->incident->reference}/evidence/{$world->item->reference}")->assertOk();
    expect($shown->json('state'))->toBe('purged')->and($shown->json('claimed_sha256'))->toBe($world->item->claimed_sha256)
        ->and($shown->json('content_readable'))->toBeFalse()->and($shown->json('original_path'))->toBe('');
});

it('keeps bytes another Evidence Item shares and removes them once nothing shares them', function (): void {
    $world = Purged::world();
    $twin = Observed::evidence($world->other, "image bytes\nsecond line\n");
    $key = objectKey($world->item);
    expect($twin->evidence_object_id)->toBe($world->item->evidence_object_id);

    Purged::purge(purger(), $world->item->reference);
    expect(Purged::store()->has($key))->toBeTrue()->and(EvidenceItem::query()->findOrFail($twin->id)->state)->toBe(EvidenceState::Stored)
        ->and(DB::table('evidence_objects')->where('id', $twin->evidence_object_id)->exists())->toBeTrue()
        ->and($world->otherObservation->refresh()->purged_at)->toBeNull();

    Purged::purge(purger(), $twin->reference);
    expect(Purged::store()->has($key))->toBeFalse()->and(DB::table('evidence_objects')->where('id', $twin->evidence_object_id)->exists())->toBeFalse();
});

it('leaves an Observation that also cites surviving Evidence, flagged for the Assertions resting on it', function (): void {
    $world = Purged::world();
    $survivor = Observed::evidence($world->incident, "other bytes\n", $world->investigator);
    $both = Api::as($world->investigator)->post(Observed::path($world->incident), Observed::body($world->item, [
        'event' => Observed::authentication('both'),
        'evidence' => [['item' => $world->item->reference, 'reference' => 'lines:1-1'], ['item' => $survivor->reference, 'reference' => 'lines:1-1']],
    ]))->assertCreated();
    $id = Json::string($both, 'observation.id');

    Purged::purge(purger(), $world->item->reference);

    $kept = Observation::query()->findOrFail($id);
    $points = PurgedSupport::among([$id]);
    expect($kept->purged_at)->toBeNull()->and($kept->summary ?? $kept->event)->not->toBeNull()
        ->and($points[$id][0]->reference)->toBe($world->item->reference)->and($points[$id][0]->contentGone)->toBeFalse()
        ->and(EvidenceItem::query()->findOrFail($survivor->id)->state)->toBe(EvidenceState::Stored);
});

it('purges one Observation and leaves its Evidence, tombstoned with its fingerprint', function (): void {
    $world = Purged::world();
    $second = Observation::query()->where('incident_id', $world->incident->id)->where('id', '<>', $world->observation->id)->firstOrFail();

    Purged::purge(purger(), $world->observation->reference);

    $gone = Observation::query()->findOrFail($world->observation->id);
    expect($gone->purged_at)->not->toBeNull()->and($gone->summary)->toBeNull()
        ->and(Tombstone::query()->where('record_id', $gone->id)->firstOrFail()->digest)->toBe($gone->fingerprint)
        ->and(EvidenceItem::query()->findOrFail($world->item->id)->state)->toBe(EvidenceState::Stored)
        ->and($second->refresh()->purged_at)->toBeNull();
});

it('purges an Incident: every owned table emptied but the tombstones, estate-wide records and other Incidents untouched', function (): void {
    $world = Purged::world();
    $entities = DB::table('entities')->count();
    $vulnerabilities = DB::table('vulnerabilities')->count();
    $instances = DB::table('vulnerability_instances')->count();
    $otherRows = collect(IncidentOwnership::tables())->mapWithKeys(static fn ($owned): array => [$owned->table => $owned->idsFor([$world->other->id])->count()])->all();
    $populated = collect(IncidentOwnership::tables())->filter(static fn ($owned): bool => $owned->idsFor([$world->incident->id])->count() > 0)->map(static fn ($owned): string => $owned->table)->values()->all();

    $id = Purged::purge(purger(), $world->incident->reference);

    foreach (IncidentOwnership::tables() as $owned) {
        if (! in_array($owned->table, ['incidents', 'evidence_items', 'observations'], true)) {
            expect($owned->idsFor([$world->incident->id])->count())->toBe(0, "{$owned->table} still holds rows of the purged Incident");
        }
    }
    expect($populated)->toContain('assertions', 'assertion_revisions', 'reviews', 'actions', 'investigations', 'vulnerability_instance_incidents', 'evidence_items', 'observations')
        ->and(DB::table('entities')->count())->toBe($entities)->and(DB::table('vulnerabilities')->count())->toBe($vulnerabilities)->and(DB::table('vulnerability_instances')->count())->toBe($instances - 1)
        ->and(collect(IncidentOwnership::tables())->mapWithKeys(static fn ($owned): array => [$owned->table => $owned->idsFor([$world->other->id])->count()])->all())->toBe($otherRows);

    $incident = $world->incident->refresh();
    expect($incident->purged_at)->not->toBeNull()->and($incident->title)->toBe('[purged]')->and($incident->summary)->toBeNull()
        ->and(Tombstone::query()->where('purge_id', $id)->where('record_type', 'incident')->firstOrFail()->reference)->toBe($world->incident->reference)
        ->and(Tombstone::query()->where('purge_id', $id)->count())->toBe(1 + 2 + 2)
        ->and(Purge::query()->findOrFail($id)->completed_at)->not->toBeNull()
        ->and(DB::table('evidence_objects')->whereIn('sha256', [$world->item->claimed_sha256, $world->derived->claimed_sha256])->exists())->toBeFalse();
    expect(Purged::store()->buckets['imladris'])->not->toHaveKey('originals/sha256/'.hash('sha256', "image bytes\nsecond line\n"));

    Api::as(Incidents::holding(Role::Investigator, $world->incident))->post(Observed::path($world->incident), [])->assertStatus(409)->assertJsonPath('code', 'incident.purged');
});

it('clears earlier audit content for purged records but keeps who, when and what, and audits the Purge itself', function (): void {
    $world = Purged::world();
    $before = auditRows('evidence_items', $world->item->id);
    expect($before)->not->toBe([])->and($before[0]['after'])->not->toBeNull();

    $admin = purger();
    $id = Purged::purge($admin, $world->item->reference);

    $rows = auditRows('evidence_items', $world->item->id);
    $kept = array_map(static fn (array $row): array => [$row['sequence'], $row['author_id'], $row['occurred_at'], $row['action']], $before);
    expect(array_map(static fn (array $row): array => [$row['sequence'], $row['author_id'], $row['occurred_at'], $row['action']], array_slice($rows, 0, count($before))))->toBe($kept);
    foreach (array_slice($rows, 0, count($before)) as $row) {
        expect([$row['before'], $row['after']])->toBe([null, null]);
    }
    $actions = array_column(array_slice($rows, count($before)), 'action');
    expect($actions)->toBe(['purge_requested', 'purged'])
        ->and($rows[count($before)]['author_id'])->toBe($admin->id)
        ->and(json_decode(Scalar::string(array_last($rows)['after'] ?? null), true))->toMatchArray(['purge_id' => $id, 'reason' => 'Out of scope: personal data, legal ref 2026-114'])
        ->and(DB::table('audit_log')->where('entity_type', 'purges')->where('entity_id', $id)->pluck('action')->all())->toBe(['completed'])
        ->and(auditRows('evidence_objects', $world->item->evidence_object_id ?? ''))->each->toMatchArray(['before' => null, 'after' => null]);
});

it('keeps content-free audit entries of everything an Incident Purge deleted exportable through the Incident', function (): void {
    $world = Purged::world();
    $admin = purger();
    $export = static fn (string $reference): array => Json::rows(Api::as($admin)->get("/api/v1/incidents/{$reference}/audit-export?limit=200")->assertOk(), 'data');
    $beforeTypes = array_count_values(array_map(Scalar::string(...), array_column($export($world->incident->reference), 'entity_type')));
    expect($beforeTypes)->toHaveKeys(['assertions', 'assessments', 'reviews', 'actions', 'investigations', 'open_questions', 'published_reports']);

    Purged::purge($admin, $world->incident->reference);

    $after = $export($world->incident->reference);
    $afterTypes = array_count_values(array_map(Scalar::string(...), array_column($after, 'entity_type')));
    foreach (['assertions', 'assessments', 'reviews', 'actions', 'investigations', 'open_questions', 'published_reports'] as $type) {
        expect($afterTypes[$type] ?? 0)->toBe($beforeTypes[$type], "{$type} entries were lost from the export");
    }
    foreach ($after as $row) {
        if (in_array($row['entity_type'], ['assertions', 'actions', 'reviews'], true)) {
            expect($row['before'])->toBeNull()->and($row['after'])->toBeNull()->and($row['author'])->not->toBeNull()->and($row['incident_reference'])->toBe($world->incident->reference);
        }
    }
    expect(array_column($export($world->other->reference), 'entity_id'))->not->toContain(...array_column($after, 'entity_id'));
});

it('only an Administrator who is a person may purge, and is refused before the body is looked at', function (): void {
    $world = Purged::world();
    $investigator = Api::as($world->investigator);
    $investigator->post('/api/v1/purges', [])->assertForbidden();
    $investigator->get('/api/v1/purges')->assertForbidden();
    Api::as(Incidents::holding(Role::BlueTeamOperator, $world->incident))->post('/api/v1/purges', ['subject' => $world->item->reference, 'reason' => 'x', 'confirm' => $world->item->reference])->assertForbidden();

    $agent = Agents::create();
    $agent->forceFill(['is_admin' => true])->save();
    Agents::api($agent)->post('/api/v1/purges', ['subject' => $world->item->reference, 'reason' => 'x', 'confirm' => $world->item->reference])->assertForbidden();

    expect(Purge::query()->count())->toBe(0)->and(EvidenceItem::query()->findOrFail($world->item->id)->state)->toBe(EvidenceState::Stored);
    Api::as(purger())->post('/api/v1/purges', [])->assertUnprocessable();
});

it('needs a reason, the reference typed again, and a record that exists', function (): void {
    $world = Purged::world();
    $admin = purger();

    Purged::ask($admin, $world->item->reference, '  ')->assertUnprocessable()->assertJsonValidationErrors('reason');
    Purged::ask($admin, $world->item->reference, 'why', 'EVD-99')->assertUnprocessable()->assertJsonValidationErrors('confirm');
    Purged::ask($admin, 'AST-1')->assertUnprocessable()->assertJsonValidationErrors('subject');
    Purged::ask($admin, 'EVD-9999')->assertNotFound();
    expect(Purge::query()->count())->toBe(0);

    Purged::ask($admin, strtolower($world->item->reference), 'typed in lower case', strtolower($world->item->reference))->assertStatus(202);
});

it('is exercised against every table an Incident owns, so a new owned table must be added to the purge world', function (): void {
    $world = Purged::world();

    $unvisited = collect(IncidentOwnership::tables())->filter(static fn ($owned): bool => $owned->idsFor([$world->incident->id])->count() === 0)->map(static fn ($owned): string => $owned->table)->values()->all();

    // A redaction review only exists once an Evidence Item or Observation is purged (RedactionReviewTest).
    expect($unvisited)->toBe(['redaction_reviews']);
});

it('refuses an Incident that still has sub-incidents which are not purged', function (): void {
    $world = Purged::world();
    $child = Incidents::create('Child', $world->incident);
    $admin = purger();

    Purged::ask($admin, $world->incident->reference)->assertUnprocessable()->assertJsonPath('code', 'purge.sub_incidents');
    Purged::purge($admin, $child->reference);
    Purged::ask($admin, $world->incident->reference)->assertStatus(202);
});

it('finishes a purge that stopped part way when asked again or run again, and never runs twice over', function (): void {
    $world = Purged::world();
    $admin = purger();
    $store = Purged::store();
    $store->failNextWipeUnder = 'derived/';

    $id = Json::string(Purged::ask($admin, $world->incident->reference)->assertStatus(202), 'id');
    expect(fn () => Purged::run($id))->toThrow(RuntimeException::class, 'S3 went away');
    expect(Purge::query()->findOrFail($id)->completed_at)->toBeNull()->and(Purge::query()->findOrFail($id)->last_error)->toContain('S3 went away')
        ->and($world->incident->refresh()->purged_at)->toBeNull();

    $again = Purged::ask($admin, $world->incident->reference)->assertStatus(202);
    expect(Json::string($again, 'id'))->toBe($id)->and(Json::string($again, 'last_error'))->toContain('S3 went away');
    Queue::assertPushed(RunPurge::class, 2);
    Purged::run($id);
    $tombstones = Tombstone::query()->count();
    Purged::run($id);

    expect(Purge::query()->findOrFail($id)->completed_at)->not->toBeNull()->and(Purge::query()->findOrFail($id)->last_error)->toBeNull()
        ->and(Tombstone::query()->count())->toBe($tombstones)->and($world->incident->refresh()->purged_at)->not->toBeNull()
        ->and(Purged::ask($admin, $world->incident->reference)->assertOk()->json('complete'))->toBeTrue();
    Purged::ask($admin, $world->incident->reference, 'a different reason')->assertConflict()->assertJsonPath('code', 'purge.already_requested');
});

it('treats a record purged along with its Incident as already purged', function (): void {
    $world = Purged::world();
    $id = Purged::purge(purger(), $world->incident->reference);

    $response = Purged::ask(purger(), $world->item->reference)->assertOk();
    expect(Json::string($response, 'id'))->toBe($id)->and(Purge::query()->count())->toBe(1);
});

it('lifts the database triggers only inside a purge and puts them back', function (): void {
    $world = Purged::world();
    Purged::purge(purger(), $world->observation->reference);

    $refused = static fn (Closure $change): Closure => static function () use ($change): mixed {
        return DB::transaction(static fn (): mixed => $change());
    };
    expect($refused(fn () => DB::table('observations')->where('id', $world->otherObservation->id)->update(['summary' => 'edited'])))->toThrow(QueryException::class, 'observations are immutable');
    expect($refused(fn () => DB::table('observations')->where('id', $world->otherObservation->id)->update(['tool' => 'edited'])))->toThrow(QueryException::class);
    expect($refused(fn () => DB::table('audit_log')->delete()))->toThrow(QueryException::class, 'audit_log is append-only');
    expect($refused(fn () => DB::table('audit_log')->update(['before' => null])))->toThrow(QueryException::class, 'audit_log is append-only');
    expect($refused(fn () => DB::table('reviews')->delete()))->toThrow(QueryException::class, 'append-only');
    expect($refused(fn () => DB::table('evidence_objects')->delete()))->toThrow(QueryException::class, 'insert-only');
    expect($refused(fn () => DB::table('purge_tombstones')->update(['reason' => 'changed'])))->toThrow(QueryException::class, 'insert-only');
    expect($refused(fn () => DB::table('purges')->delete()))->toThrow(QueryException::class, 'never deleted');
    expect($refused(fn () => DB::table('evidence_items')->where('id', $world->item->id)->update(['original_path' => '/other'])))->toThrow(QueryException::class, 'provenance never changes');
});

it('drops stored API responses that repeat what was purged', function (): void {
    $world = Purged::world();
    $api = Api::as($world->investigator)->idempotent('submit-1');
    $api->post(Observed::path($world->incident), Observed::body($world->item, ['event' => Observed::authentication('stored-response')]))->assertCreated();
    expect(DB::table('idempotency_keys')->where('key', 'submit-1')->exists())->toBeTrue();

    Purged::purge(purger(), $world->item->reference);

    expect(DB::table('idempotency_keys')->where('key', 'submit-1')->exists())->toBeFalse();
});

it('drops every stored API response scoped to the Incident, whatever it names, and keeps other Incidents\'', function (): void {
    $world = Purged::world();
    $api = Api::as($world->investigator);
    $api->idempotent('named')->post(Observed::path($world->incident), Observed::body($world->item, ['event' => Observed::authentication('named-response')]))->assertCreated();
    $api->idempotent('bulk')->post(Observed::path($world->incident, '/bulk'), ['items' => [Observed::body($world->item, ['event' => Observed::authentication('bulk-response')])]]);
    $elsewhere = Incidents::create('Elsewhere');
    Incidents::grant($world->investigator, $elsewhere, Role::Investigator);
    $other = Observed::evidence($elsewhere, by: $world->investigator);
    $api->idempotent('elsewhere')->post(Observed::path($elsewhere), Observed::body($other))->assertCreated();
    expect(DB::table('idempotency_keys')->whereIn('key', ['named', 'bulk'])->count())->toBe(2);

    Purged::purge(purger(), $world->observation->reference);

    expect(DB::table('idempotency_keys')->whereIn('key', ['named', 'bulk'])->count())->toBe(0)
        ->and(DB::table('idempotency_keys')->where('key', 'elsewhere')->exists())->toBeTrue();
});

it('lists and shows Purges for Administrators', function (): void {
    $world = Purged::world();
    $admin = purger();
    $id = Purged::purge($admin, $world->observation->reference);

    $list = Api::as($admin)->get('/api/v1/purges')->assertOk();
    expect(Json::rows($list, 'data'))->toHaveCount(1)->and($list->json('data.0'))->toMatchArray(['id' => $id, 'subject' => 'observation', 'subject_reference' => $world->observation->reference, 'requested_by' => $admin->username, 'complete' => true, 'purged_records' => 1]);
    Api::as($admin)->get("/api/v1/purges/{$id}")->assertOk()->assertJsonPath('reason', 'Out of scope: personal data, legal ref 2026-114');
    Api::as($admin)->get('/api/v1/purges/'.Str::uuid())->assertNotFound();
});

it('freezes an Incident from the moment its Purge is requested, before the run starts', function (): void {
    $world = Purged::world();
    Purged::ask(purger(), $world->incident->reference)->assertStatus(202);
    $api = Api::as($world->investigator);

    $api->post(Observed::path($world->incident), Observed::body($world->item, ['event' => Observed::authentication('late')]))->assertConflict()->assertJsonPath('code', 'incident.purging');
    $api->post(Asserted::path($world->incident), Asserted::body($world->host))->assertConflict()->assertJsonPath('code', 'incident.purging');
    $api->get(Asserted::path($world->incident))->assertOk();
});

it('refuses new citations of Evidence or Observations that are purged or being purged, and writes to them', function (): void {
    $world = Purged::world();
    $admin = purger();
    $api = Api::as($world->investigator);
    Purged::ask($admin, $world->item->reference)->assertStatus(202);

    $api->post(Observed::path($world->incident), Observed::body($world->item, ['event' => Observed::authentication('late')]))->assertUnprocessable()->assertJsonPath('errors./evidence/0/item.0', fn (string $m): bool => str_contains($m, 'purged'));
    $api->post(Observed::path($world->incident), Observed::body($world->derived, ['event' => Observed::authentication('late')]))->assertUnprocessable();
    $api->post("/api/v1/incidents/{$world->incident->reference}/evidence", [...Evidence::body("from a purged source\n"), 'derived_from' => $world->derived->reference])->assertStatus(410)->assertJsonPath('code', 'evidence.purged');

    Purged::purge($admin, $world->observation->reference);
    $api->post(Asserted::path($world->incident), Asserted::body($world->host, ['links' => [Asserted::supports($world->observation)]]))->assertUnprocessable();
    $api->post(Observed::path($world->incident, "/{$world->observation->reference}/retraction"), ['reason' => 'late'])->assertStatus(410)->assertJsonPath('code', 'observation.purged');
});

it('blanks the purpose of Agent Runs opened in a purged Incident and clears their earlier audit content', function (): void {
    $world = Purged::world();
    $run = Agents::openRun(Agents::create());
    $run->forceFill(['incident_id' => $world->incident->id, 'purpose' => 'Look into whose laptop this is'])->save();

    Purged::purge(purger(), $world->incident->reference);

    expect(DB::table('agent_runs')->where('id', $run->id)->value('purpose'))->toBe('[purged]')
        ->and(json_encode(auditRows('agent_runs', $run->id)))->not->toContain('laptop');
});

it('keeps Entities and Vulnerabilities, removes Instances only the purged Incident held, and keeps those another Incident also holds', function (): void {
    $world = Purged::world();
    $api = Api::as($world->investigator);
    $shared = Json::string($api->get('/api/v1/vulnerabilities?q=CVE-2024-3094'), 'data.0.reference');
    $second = Vulnerable::register($api, 'CVE-2024-0001');
    $only = Vulnerable::instance($world->incident, $api, $second, $world->host);
    $elsewhere = Incidents::holding(Role::Investigator, $world->other);
    $sharedInstance = Json::string($api->get("/api/v1/incidents/{$world->incident->reference}/vulnerability-instances"), 'data.0.reference');
    Vulnerable::instance($world->other, Api::as($elsewhere), $shared, $world->host);
    $entities = DB::table('entities')->count();
    $vulnerabilities = DB::table('vulnerabilities')->count();

    Purged::purge(purger(), $world->incident->reference);

    $left = DB::table('vulnerability_instances')->pluck('id')->all();
    $reference = static fn (string $ref): ?string => ($id = DB::table('vulnerability_instances')->where('reference_number', (int) substr($ref, 4))->value('id')) === null ? null : Scalar::string($id);
    expect(DB::table('entities')->count())->toBe($entities)->and(DB::table('vulnerabilities')->count())->toBe($vulnerabilities)
        ->and($reference($only))->toBeNull()
        ->and($left)->toHaveCount(1)
        ->and($reference($sharedInstance))->not->toBeNull();
});

it('removes the trailing Revisions of an Entity that an Agent Run of the purged Incident recorded, and keeps the Entity as it was before', function (): void {
    $world = Purged::world();
    $agent = Agents::create();
    Incidents::grant($agent, $world->incident, Role::Agent);
    $run = AgentRun::query()->create(['agent_id' => $agent->id, 'incident_id' => $world->incident->id, 'model' => 'claude-test', 'tools' => ['imladris'], 'purpose' => 'Triage', 'opened_at' => now(), 'last_activity_at' => now()]);
    $entity = $world->host->refresh();
    $before = EntityRevision::query()->where('record_id', $entity->id)->count();
    $payload = EntityRevision::query()->findOrFail($entity->current_revision_id)->typed();
    $mined = $payload->withIdentifiers([...$payload->identifiers, Estate::identifier(IdentifierNamespace::Hostname, 'mined-from-the-incident')]);
    $revised = app(Entities::class)->revise($entity, $mined, (string) $entity->current_revision_id, new RevisionContext($agent, $run->id, 'Alias seen in the logs'));
    expect(EntityRevision::query()->where('record_id', $entity->id)->count())->toBe($before + 1)
        ->and(DB::table('entity_identifiers')->where('entity_id', $entity->id)->where('value', 'mined-from-the-incident')->exists())->toBeTrue();

    Purged::purge(purger(), $world->incident->reference);

    $kept = $entity->refresh();
    expect(EntityRevision::query()->where('record_id', $entity->id)->count())->toBe($before)
        ->and($kept->current_revision_id)->not->toBe($revised->current_revision_id)
        ->and(DB::table('entity_identifiers')->where('entity_id', $entity->id)->where('value', 'mined-from-the-incident')->exists())->toBeFalse()
        ->and(DB::table('audit_log')->where('entity_type', 'entities')->where('entity_id', $entity->id)->get()->every(static fn (object $row): bool => $row->before === null && $row->after === null))->toBeTrue();
});

it('keeps an Entity Revision a person recorded after the Agent Run Revision, since the content built on it', function (): void {
    $world = Purged::world();
    $agent = Agents::create();
    Incidents::grant($agent, $world->incident, Role::Agent);
    $run = AgentRun::query()->create(['agent_id' => $agent->id, 'incident_id' => $world->incident->id, 'model' => 'claude-test', 'tools' => ['imladris'], 'purpose' => 'Triage', 'opened_at' => now(), 'last_activity_at' => now()]);
    $entity = $world->host->refresh();
    $payload = EntityRevision::query()->findOrFail($entity->current_revision_id)->typed();
    $first = app(Entities::class)->revise($entity, $payload->withIdentifiers([...$payload->identifiers, Estate::identifier(IdentifierNamespace::Hostname, 'agent-alias')]), (string) $entity->current_revision_id, new RevisionContext($agent, $run->id, 'Alias'));
    $later = EntityRevision::query()->findOrFail($first->current_revision_id)->typed();
    app(Entities::class)->revise($first, new EntityPayload($later->kind, 'Renamed by a person', $later->description, $later->identifiers), (string) $first->current_revision_id, new RevisionContext($world->investigator, null, 'Rename'));
    $count = EntityRevision::query()->where('record_id', $entity->id)->count();

    Purged::purge(purger(), $world->incident->reference);

    expect(EntityRevision::query()->where('record_id', $entity->id)->count())->toBe($count);
});
