<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Observations\Observation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;

it('stores an OCSF event in our envelope and returns it', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));

    $response = $api->post(Observed::path($incident), Observed::body($item))->assertCreated()->assertJsonPath('status', 'created');

    $observation = Observation::query()->findOrFail(Json::string($response, 'observation.id'));
    expect($response->json('observation.reference'))->toStartWith('OBS-')
        ->and($observation->ocsf_version)->toBe('1.10.0')
        ->and($observation->class_uid)->toBe(3002)
        ->and($observation->occurred_earliest?->toIso8601String())->toBe('2026-10-14T02:14:07+00:00')
        ->and($observation->source_timestamp)->toBe('Oct 14 03:14:07')
        ->and($observation->source_timezone)->toBe('Europe/London')
        ->and($observation->timezone_assumed)->toBeTrue()
        ->and($observation->imported_at)->not->toBeNull()
        ->and($observation->citations->map(fn ($c) => $c->reference)->all())->toBe(['lines:1-1'])
        ->and($observation->sourceTree()['raw'])->toContain('sshd[991]')
        ->and($response->json('observation.class_name'))->toBe('Authentication')
        ->and($response->json('observation.event'))->toBeNull();

    $shown = $api->get(Observed::path($incident, '/'.$observation->reference))->assertOk();
    expect($shown->json('event.user.name'))->toBe('deploy')->and($shown->json('evidence.0.evidence_reference'))->toBe($item->reference);
});

it('keeps an unknown time unknown and never fills it', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));

    $response = $api->post(Observed::path($incident), Observed::body($item, ['occurred' => ['source_timestamp' => 'sometime in October']]))->assertCreated();

    expect($response->json('observation.time.earliest'))->toBeNull()
        ->and($response->json('observation.time.latest'))->toBeNull()
        ->and($response->json('observation.time.source_timestamp'))->toBe('sometime in October');
});

it('takes the event time as exact when no interval is given and holds it to the interval when there is one', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $event = [...Observed::authentication(), 'time' => 1_760_408_047_000];

    $derived = $api->post(Observed::path($incident), Observed::body($item, ['event' => $event, 'occurred' => null]))->assertCreated();
    expect($derived->json('observation.time.earliest'))->toBe('2025-10-14T02:14:07+00:00')
        ->and($derived->json('observation.time.latest'))->toBe('2025-10-14T02:14:07+00:00');

    $outside = $api->post(Observed::path($incident), Observed::body($item, ['event' => $event]))->assertUnprocessable();
    expect($outside->json('errors'))->toHaveKey('/event/time');
});

it('names the JSON pointer and the OCSF attribute of each event problem', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));

    $missing = Observed::authentication();
    unset($missing['class_uid']);
    $api->post(Observed::path($incident), Observed::body($item, ['event' => $missing]))->assertUnprocessable()
        ->assertJsonPath('errors./event/class_uid.0', 'required (OCSF base_event.class_uid)');

    $bad = [...Observed::authentication(), 'activity_id' => 'logon', 'src_endpoint' => ['ip' => 'not-an-ip'], 'user' => 'deploy'];
    $errors = Json::row($api->post(Observed::path($incident), Observed::body($item, ['event' => $bad]))->assertUnprocessable(), 'errors');
    $text = static fn (string $pointer): string => json_encode($errors[$pointer], JSON_THROW_ON_ERROR);
    expect($text('/event/activity_id'))->toContain('must be integer')->toContain('OCSF authentication.activity_id')
        ->and($text('/event/src_endpoint/ip'))->toContain('OCSF network_endpoint.ip')
        ->and($text('/event/user'))->toContain('OCSF authentication.user');
});

it('accepts a deprecated class with a warning and refuses an unknown class', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));

    $event = ['class_uid' => 5002, 'category_uid' => 5, 'activity_id' => 1, 'type_uid' => 500201, 'severity_id' => 1, 'device' => ['hostname' => 'web-03', 'type_id' => 1], 'metadata' => ['version' => '1.10.0', 'product' => ['name' => 'agent']]];
    $deprecated = $api->post(Observed::path($incident), Observed::body($item, ['event' => $event]));
    $deprecated->assertCreated();
    expect($deprecated->json('observation.class_deprecated'))->toBeTrue()
        ->and($deprecated->json('warnings.0.pointer'))->toBe('/event/class_uid')
        ->and($deprecated->json('warnings.0.message'))->toContain('deprecated');

    $api->post(Observed::path($incident), Observed::body($item, ['event' => ['class_uid' => 9999]]))->assertUnprocessable()
        ->assertJsonPath('errors./event/class_uid.0', fn (string $m): bool => str_contains($m, 'not an OCSF 1.10.0 class'));
});

it('refuses an event that claims another OCSF version', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $event = Observed::authentication();
    $event['metadata'] = ['version' => '1.9.0', 'product' => ['name' => 'OpenSSH']];

    Api::as(Incidents::holding(Role::Investigator, $incident))->post(Observed::path($incident), Observed::body($item, ['event' => $event]))
        ->assertUnprocessable()->assertJsonPath('errors./event/metadata/version.0', fn (string $m): bool => str_contains($m, 'must be 1.10.0'));
});

it('takes `other` as a summary and verbatim fields only', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $other = ['kind' => 'other', 'event' => null, 'summary' => 'Badge reader log: door 4 opened'];

    $api->post(Observed::path($incident), Observed::body($item, $other))->assertCreated()
        ->assertJsonPath('observation.kind', 'other')->assertJsonPath('observation.summary', 'Badge reader log: door 4 opened')->assertJsonPath('observation.ocsf_version', null);

    $api->post(Observed::path($incident), Observed::body($item, [...$other, 'summary' => null]))->assertUnprocessable()->assertJsonPath('errors./summary.0', fn (string $m): bool => str_contains($m, 'Required for `other`'));
    $api->post(Observed::path($incident), Observed::body($item, [...$other, 'event' => Observed::authentication()]))->assertUnprocessable()->assertJsonStructure(['errors' => ['/event']]);
});

it('validates the envelope: evidence, references, time and provenance', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $elsewhere = Observed::evidence(Incidents::create());
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));

    $response = $api->post(Observed::path($incident), Observed::body($item, [
        'evidence' => [['item' => $elsewhere->reference, 'reference' => 'lines:1-1'], ['item' => $item->reference, 'reference' => 'lines:0-2'], ['item' => $item->reference, 'reference' => 'bytes:0-9999']],
        'occurred' => ['earliest' => '2026-10-14 02:14:07', 'latest' => '2026-10-13T00:00:00Z', 'source_timezone' => 'Mars/Base', 'timezone_assumed' => 'yes'],
        'provenance' => ['method' => 'guess'],
        'surprise' => true,
    ]))->assertUnprocessable();

    expect(array_keys(Json::row($response, 'errors')))->toContain('/evidence/0/item', '/evidence/1/reference', '/evidence/2/reference', '/occurred/earliest', '/occurred/source_timezone', '/occurred/timezone_assumed', '/provenance/method', '/provenance/tool', '/surprise');
});

it('returns the existing Observation for the same content under any key, in any evidence order', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $second = Observed::evidence($incident, "other file\n");
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $cites = [['item' => $item->reference, 'reference' => 'lines:1-1'], ['item' => $second->reference, 'reference' => 'lines:1-1']];
    $body = Observed::body($item, ['evidence' => $cites]);

    $first = $api->idempotent('key-a')->post(Observed::path($incident), $body)->assertCreated();
    $again = Api::as(Incidents::holding(Role::Reviewer, $incident));
    expect($again)->not->toBeNull();

    $reordered = [...$body, 'evidence' => array_reverse($cites), 'provenance' => ['method' => 'manual', 'tool' => 'someone else']];
    $repeat = Api::as(Incidents::holding(Role::Investigator, $incident))->idempotent('key-b')->post(Observed::path($incident), $reordered)->assertOk();

    expect($repeat->json('status'))->toBe('duplicate')->and($repeat->json('observation.id'))->toBe($first->json('observation.id'))
        ->and(Observation::query()->count())->toBe(1);
});

it('does not treat the same content in another Incident as a duplicate', function (): void {
    $a = Incidents::create();
    $b = Incidents::create();
    $bodyA = Observed::body(Observed::evidence($a));
    $bodyB = Observed::body(Observed::evidence($b));

    Api::as(Incidents::holding(Role::Investigator, $a))->post(Observed::path($a), $bodyA)->assertCreated();
    Api::as(Incidents::holding(Role::Investigator, $b))->post(Observed::path($b), $bodyB)->assertCreated();

    expect(Observation::query()->count())->toBe(2);
});

it('links Entities, following merge redirects', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $investigator);

    $response = Api::as($investigator)->post(Observed::path($incident), Observed::body($item, ['entities' => [['entity' => $web->reference, 'role' => 'target'], ['entity' => 'ENT-99999']]]))->assertUnprocessable();
    expect(array_keys(Json::row($response, 'errors')))->toBe(['/entities/1/entity']);

    $created = Api::as($investigator)->post(Observed::path($incident), Observed::body($item, ['entities' => [['entity' => $web->reference, 'role' => 'target']]]))->assertCreated();
    expect($created->json('observation.entities.0.reference'))->toBe($web->reference)
        ->and($created->json('observation.entities.0.name'))->toBe('WEB-03')
        ->and($created->json('observation.entities.0.role'))->toBe('target');
});

it('is immutable and audits the envelope without the content', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $response = Api::as(Incidents::holding(Role::Investigator, $incident))->post(Observed::path($incident), Observed::body($item))->assertCreated();
    $observation = Observation::query()->findOrFail(Json::string($response, 'observation.id'));

    $refused = static fn (Closure $change): Closure => static fn (): mixed => DB::transaction(static fn (): mixed => $change());
    expect(fn () => $observation->update(['tool' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $observation->delete())->toThrow(LogicException::class)
        ->and($refused(fn () => DB::table('observations')->where('id', $observation->id)->update(['tool' => 'x'])))->toThrow(QueryException::class)
        ->and($refused(fn () => DB::table('observations')->where('id', $observation->id)->delete()))->toThrow(QueryException::class)
        ->and($refused(fn () => DB::table('observation_evidence')->where('observation_id', $observation->id)->delete()))->toThrow(QueryException::class);

    $audit = DB::table('audit_log')->where('entity_type', 'observations')->where('entity_id', $observation->id)->first();
    assert($audit !== null && is_string($audit->after));
    expect($audit->action)->toBe('created')->and($audit->after)->toContain('fingerprint')->and($audit->after)->not->toContain('sshd[991]')->and($audit->after)->not->toContain('OpenSSH');
});

it('keeps a literal empty object in the event an object', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $body = json_encode(['schema_version' => 1, ...Observed::body($item, ['event' => [...Observed::authentication(), 'unmapped' => new stdClass]])], JSON_THROW_ON_ERROR);

    $response = Api::as(Incidents::holding(Role::Investigator, $incident))->postRaw(Observed::path($incident), $body)->assertCreated();

    $stored = Observation::query()->findOrFail(Json::string($response, 'observation.id'));
    expect($stored->event)->toContain('"unmapped": {}')->and($stored->eventTree()['unmapped'] ?? null)->toBe([]);
});

it('refuses to cite Evidence whose bytes failed verification', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $item = Observed::evidence($incident, by: $investigator);
    DB::table('evidence_items')->where('id', $item->id)->update(['state' => 'failed', 'failure' => 'digest mismatch']);

    Api::as($investigator)->post(Observed::path($incident), Observed::body($item))->assertUnprocessable()
        ->assertJsonPath('errors./evidence/0/item.0', fn (string $m): bool => str_contains($m, 'failed verification'));
});
