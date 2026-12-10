<?php

declare(strict_types=1);

use App\Evidence\EvidenceAccessEntry;
use App\Evidence\EvidenceItem;
use App\Evidence\Reference;
use App\Incidents\Incident;
use App\Incidents\Role;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Evidence;
use Tests\Support\FakeObjectStore;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Web;

const LOG = "alpha\nbravo\ncharlie\ndelta\necho";

function rangeStore(): FakeObjectStore
{
    config(['evidence.part_size' => 10]);
    Queue::fake();

    return FakeObjectStore::install();
}

/** @param array<string, mixed> $overrides */
function stored(Incident $incident, FakeObjectStore $store, string $bytes = LOG, array $overrides = []): EvidenceItem
{
    return Evidence::verify(Evidence::upload(Api::as(Incidents::holding(Role::Investigator, $incident)), $store, $incident, $bytes, $overrides));
}

function contentPath(Incident $incident, EvidenceItem $item, string $query): string
{
    return "/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}/content?{$query}";
}

it('parses and prints Evidence References', function (): void {
    expect((string) Reference::parse('bytes:0-99'))->toBe('bytes:0-99')
        ->and((string) Reference::parse('lines:3-3'))->toBe('lines:3-3')
        ->and((string) Reference::parse('record:evt-1'))->toBe('record:evt-1')
        ->and(Reference::parse('bytes:5-1'))->toBeNull()
        ->and(Reference::parse('lines:0-4'))->toBeNull()
        ->and(Reference::parse('bytes:-1-4'))->toBeNull()
        ->and(Reference::parse('record:'))->toBeNull()
        ->and(Reference::parse('chars:1-2'))->toBeNull();
});

it('serves a byte range and a line range of a stored Item', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $item = stored($incident, $store);
    $reader = Api::as(Incidents::holding(Role::Reviewer, $incident));

    $bytes = $reader->get(contentPath($incident, $item, 'bytes=6-10'))->assertOk();
    expect($bytes->getContent())->toBe('bravo')
        ->and($bytes->headers->get('X-Evidence-Reference'))->toBe('bytes:6-10')
        ->and($bytes->headers->get('X-Evidence-Total-Size'))->toBe((string) strlen(LOG))
        ->and($bytes->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($bytes->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $lines = $reader->get(contentPath($incident, $item, 'lines=2-3'))->assertOk();
    expect($lines->getContent())->toBe("bravo\ncharlie\n")->and($lines->headers->get('X-Evidence-Reference'))->toBe('lines:2-3');

    $clamped = $reader->get(contentPath($incident, $item, 'lines=4-99'))->assertOk();
    expect($clamped->getContent())->toBe("delta\necho")->and($clamped->headers->get('X-Evidence-Reference'))->toBe('lines:4-5');
    expect($reader->get(contentPath($incident, $item, 'bytes=26-9999'))->assertOk()->getContent())->toBe('echo');
    expect(EvidenceAccessEntry::query()->count())->toBe(0);
});

it('refuses ranges that are missing, malformed, past the end, too large or not stored', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $item = stored($incident, $store);
    $reader = Api::as(Incidents::holding(Role::Reviewer, $incident));

    $reader->get(contentPath($incident, $item, ''))->assertStatus(422)->assertJsonPath('code', 'evidence.range_invalid');
    $reader->get(contentPath($incident, $item, 'bytes=1-2&lines=1-2'))->assertStatus(422);
    $reader->get(contentPath($incident, $item, 'bytes=9-2'))->assertStatus(422);
    $reader->get(contentPath($incident, $item, 'lines=0-2'))->assertStatus(422);
    $reader->get(contentPath($incident, $item, 'bytes=abc'))->assertStatus(422);
    $reader->get(contentPath($incident, $item, 'bytes=500-600'))->assertStatus(416);
    $reader->get(contentPath($incident, $item, 'lines=9-12'))->assertStatus(416);
    config(['evidence.max_read_bytes' => 5]);
    $reader->get(contentPath($incident, $item, 'bytes=0-9'))->assertStatus(422)->assertJsonPath('code', 'evidence.range_too_large');
    $reader->get(contentPath($incident, $item, 'lines=1-3'))->assertStatus(422)->assertJsonPath('code', 'evidence.range_too_large');

    $registering = Api::as(Incidents::holding(Role::Investigator, $incident));
    $pending = EvidenceItem::query()->findOrFail(Json::string($registering->post("/api/v1/incidents/{$incident->reference}/evidence", Evidence::body('later')), 'item.id'));
    $registering->get(contentPath($incident, $pending, 'bytes=0-1'))->assertStatus(409)->assertJsonPath('code', 'evidence.not_stored');
});

it('lets only holders of evidence.read_restricted read Restricted bytes, logging every read before returning them', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $item = stored($incident, $store, LOG, ['sensitivity' => 'restricted']);
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $reviewer = Incidents::holding(Role::Reviewer, $incident);
    $operator = Api::as(Incidents::holding(Role::BlueTeamOperator, $incident));

    expect($item->sensitivity->value)->toBe('restricted');
    $operator->get("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}")->assertOk()
        ->assertJsonPath('sensitivity', 'restricted')->assertJsonPath('content_readable', false)
        ->assertJsonPath('metadata_withheld', true)->assertJsonPath('original_path', null)->assertJsonPath('collector', null)
        ->assertJsonPath('claimed_sha256', null)->assertJsonPath('source_uri', null)->assertJsonPath('stored_sha256', null);
    Api::as($investigator)->get("/api/v1/incidents/{$incident->reference}/evidence/{$item->reference}")->assertOk()
        ->assertJsonPath('metadata_withheld', false)->assertJsonPath('original_path', '/var/log/auth.log')->assertJsonPath('claimed_sha256', hash('sha256', LOG));
    $operator->get(contentPath($incident, $item, 'bytes=0-4'))->assertForbidden()->assertJsonPath('code', 'evidence.restricted');
    expect(EvidenceAccessEntry::query()->count())->toBe(0);

    $served = Api::as($investigator)->get(contentPath($incident, $item, 'lines=1-2'))->assertOk();
    expect($served->getContent())->toBe("alpha\nbravo\n");
    Api::as($reviewer)->get(contentPath($incident, $item, 'bytes=0-99999'))->assertOk();

    $log = EvidenceAccessEntry::query()->orderBy('occurred_at')->orderBy('id')->get();
    expect($log)->toHaveCount(2)
        ->and($log->pluck('principal_id')->all())->toEqualCanonicalizing([$investigator->id, $reviewer->id])
        ->and($log->pluck('requested')->all())->toEqualCanonicalizing(['lines:1-2', 'bytes:0-99999'])
        ->and($log->pluck('served')->all())->toEqualCanonicalizing(['lines:1-2', 'bytes:0-'.(strlen(LOG) - 1)])
        ->and($log->pluck('bytes_served')->all())->toEqualCanonicalizing([12, strlen(LOG)])
        ->and($log->every(fn (EvidenceAccessEntry $row): bool => $row->evidence_item_id === $item->id))->toBeTrue()
        ->and(DB::table('audit_log')->where('entity_type', 'evidence_access_log')->where('action', 'created')->count())->toBe(2);
});

it('does not return Restricted bytes when the access log cannot be written', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $item = stored($incident, $store, LOG, ['sensitivity' => 'restricted']);
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    DB::unprepared('alter table evidence_access_log add constraint refuse_all check (false) not valid');

    $response = $investigator->get(contentPath($incident, $item, 'bytes=0-4'));

    expect($response->getStatusCode())->toBe(500)->and($response->getContent())->not->toContain('alpha');
});

it('never lets an unauthorised Agent reach Restricted evidence, end to end through its Run', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $item = stored($incident, $store, LOG, ['sensitivity' => 'restricted']);
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);
    $api = Agents::api($agent, 'agent:read')->inRun($run->id);
    $base = "/api/v1/incidents/{$incident->reference}/evidence";

    $api->get("{$base}/{$item->reference}")->assertOk()->assertJsonPath('content_readable', false);
    $api->get(contentPath($incident, $item, 'bytes=0-4'))->assertForbidden()->assertJsonPath('code', 'evidence.restricted');
    $api->get(contentPath($incident, $item, 'lines=1-5'))->assertForbidden();
    Agents::api($agent, 'agent:write')->inRun($run->id)->idempotent('derive-1')
        ->post($base, [...Evidence::body('redacted'), 'derived_from' => $item->reference])->assertForbidden();
    Agents::api($agent, 'agent:read')->get(contentPath($incident, $item, 'bytes=0-4'))->assertStatus(403);
    expect(EvidenceAccessEntry::query()->count())->toBe(0)->and(EvidenceItem::query()->count())->toBe(1);

    $standard = stored($incident, $store, 'public bytes', ['original_path' => '/pub']);
    expect($api->get(contentPath($incident, $standard, 'bytes=0-5'))->assertOk()->getContent())->toBe('public');
});

it('registers Derived Evidence that records its source, lives under the derived prefix and stays Restricted like its source', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $source = stored($incident, $store, LOG, ['sensitivity' => 'restricted']);
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    $redacted = "alpha\n[redacted]\ncharlie";

    $registered = $investigator->post("/api/v1/incidents/{$incident->reference}/evidence", [...Evidence::body($redacted, '/redacted.log'), 'derived_from' => $source->reference])->assertCreated();
    $derived = EvidenceItem::query()->findOrFail(Json::string($registered, 'item.id'));
    expect($registered->json('item.derived_from'))->toBe($source->reference)->and($registered->json('item.sensitivity'))->toBe('restricted');
    foreach (Json::rows($registered, 'upload.parts') as $part) {
        assert(is_int($part['number']) && is_int($part['size']));
        $store->putPart((string) $derived->upload_id, $part['number'], substr($redacted, ($part['number'] - 1) * 10, $part['size']));
    }
    $investigator->post("/api/v1/incidents/{$incident->reference}/evidence/{$derived->reference}/complete")->assertOk();
    $derived = Evidence::verify($derived);

    expect($derived->derived_from_evidence_item_id)->toBe($source->id)
        ->and($derived->object?->key)->toBe('derived/sha256/'.hash('sha256', $redacted))
        ->and($store->has('derived/sha256/'.hash('sha256', $redacted)))->toBeTrue()
        ->and($derived->derivedFrom?->id)->toBe($source->id)
        ->and($investigator->get(contentPath($incident, $derived, 'bytes=0-4'))->getContent())->toBe('alpha');
    $investigator->get("/api/v1/incidents/{$incident->reference}/evidence/{$source->reference}")->assertOk();
    expect(EvidenceAccessEntry::query()->where('evidence_item_id', $derived->id)->count())->toBe(1);
});

it('rejects a source that is not an Item of the Incident, and a Derived Item that names itself', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $other = Incidents::create();
    $elsewhere = stored($other, $store, 'elsewhere');
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    $path = "/api/v1/incidents/{$incident->reference}/evidence";

    $investigator->post($path, [...Evidence::body('a'), 'derived_from' => $elsewhere->reference])->assertStatus(422)->assertJsonPath('code', 'evidence.derived_from_unknown');
    $investigator->post($path, [...Evidence::body('a'), 'derived_from' => 'EVD-999'])->assertStatus(422);
    $investigator->post($path, [...Evidence::body('a'), 'sensitivity' => 'secret'])->assertStatus(422);
    expect(EvidenceItem::query()->where('incident_id', $incident->id)->count())->toBe(0);

    $item = stored($incident, $store, 'x');
    expect(fn () => $item->newQuery()->whereKey($item->id)->update(['derived_from_evidence_item_id' => $item->id]))->toThrow(QueryException::class);
});

it('shows a Read-only stakeholder derived Items only, and their bytes only when neither they nor their source are Restricted', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $original = stored($incident, $store, LOG);
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    $registered = $investigator->post("/api/v1/incidents/{$incident->reference}/evidence", [...Evidence::body('summary', '/summary.txt'), 'derived_from' => $original->reference])->assertCreated();
    $derived = EvidenceItem::query()->findOrFail(Json::string($registered, 'item.id'));
    $store->putPart((string) $derived->upload_id, 1, 'summary');
    $investigator->post("/api/v1/incidents/{$incident->reference}/evidence/{$derived->reference}/complete")->assertOk();
    $derived = Evidence::verify($derived);
    $stakeholder = Api::as($person = Incidents::holding(Role::ReadOnlyStakeholder, $incident));
    $base = "/api/v1/incidents/{$incident->reference}/evidence";

    $list = $stakeholder->get($base)->assertOk();
    expect(array_column(Json::rows($list, 'data'), 'reference'))->toBe([$derived->reference])
        ->and($list->json('data.0.derived_from'))->toBeNull()
        ->and($list->json('data.0.content_readable'))->toBeTrue();
    $stakeholder->get("{$base}/{$original->reference}")->assertNotFound();
    $stakeholder->get(contentPath($incident, $original, 'bytes=0-4'))->assertNotFound();
    expect($stakeholder->get(contentPath($incident, $derived, 'bytes=0-6'))->assertOk()->getContent())->toBe('summary');

    Web::as($person)->get("/incidents/{$incident->reference}/evidence/{$derived->reference}")->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Evidence/Show')->where('detail.item.content_readable', true)->where('detail.item.derived_from', null));
    Web::as($person)->get("/incidents/{$incident->reference}/evidence/{$original->reference}")->assertNotFound();
    expect(EvidenceAccessEntry::query()->count())->toBe(0);

    $secret = stored($incident, $store, 'secret source
', ['sensitivity' => 'restricted']);
    $laundered = $investigator->post($base, [...Evidence::body('innocent', '/innocent.txt'), 'derived_from' => $secret->reference, 'sensitivity' => 'standard'])->assertCreated();
    $item = EvidenceItem::query()->findOrFail(Json::string($laundered, 'item.id'));
    $store->putPart((string) $item->upload_id, 1, 'innocent');
    $investigator->post("{$base}/{$item->reference}/complete")->assertOk();
    Evidence::verify($item);
    expect($laundered->json('item.sensitivity'))->toBe('restricted');
    $stakeholder->get(contentPath($incident, $item, 'bytes=0-6'))->assertForbidden();
});

it('keeps sensitivity, derivation and the access log immutable in the database', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $item = stored($incident, $store, LOG, ['sensitivity' => 'restricted']);
    Api::as(Incidents::holding(Role::Investigator, $incident))->get(contentPath($incident, $item, 'bytes=0-4'))->assertOk();
    $entry = EvidenceAccessEntry::query()->firstOrFail();

    expect(fn () => DB::table('evidence_items')->where('id', $item->id)->update(['sensitivity' => 'standard']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('evidence_access_log')->where('id', $entry->id)->update(['bytes_served' => 0]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('evidence_access_log')->where('id', $entry->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::statement('truncate evidence_access_log'))->toThrow(QueryException::class);
});

it('keeps original and derived bytes under their own prefixes even when the bytes are identical, in either order', function (): void {
    $store = rangeStore();
    $incident = Incidents::create();
    $source = stored($incident, $store, 'source bytes');
    $derivedFirst = stored($incident, $store, 'same bytes', ['derived_from' => $source->reference]);
    $originalAfter = stored($incident, $store, 'same bytes');
    $originalFirst = stored($incident, $store, 'other bytes');
    $derivedAfter = stored($incident, $store, 'other bytes', ['derived_from' => $source->reference]);

    expect($derivedFirst->object?->key)->toBe('derived/sha256/'.hash('sha256', 'same bytes'))
        ->and($originalAfter->object?->key)->toBe('originals/sha256/'.hash('sha256', 'same bytes'))
        ->and($originalFirst->object?->key)->toBe('originals/sha256/'.hash('sha256', 'other bytes'))
        ->and($derivedAfter->object?->key)->toBe('derived/sha256/'.hash('sha256', 'other bytes'))
        ->and(stored($incident, $store, 'same bytes')->evidence_object_id)->toBe($originalAfter->evidence_object_id);
});
