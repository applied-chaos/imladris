<?php

declare(strict_types=1);

use App\Actions\ActionPurpose;
use App\Assertions\AssertionType;
use App\Entities\IdentifierNamespace;
use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use App\Observations\Observation;
use App\Ocsf\Vendor;
use App\Timeline\Track;
use App\Timeline\TrackMap;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;
use Tests\Support\Timelined;
use Tests\Support\Vulnerable;

it('puts Observations, Assertions and Actions on separate tracks, oldest first, never mixing attacker and defender', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $item = Observed::evidence($incident, by: $investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.id');
    $assertion = Timelined::assertion($incident, $investigator, $host, '2026-10-14T02:20:00Z', '2026-10-14T02:20:00Z', ['type' => 'exfiltration']);
    $contain = Timelined::action($incident, $investigator, $host, '2026-10-14T02:30:00Z', '2026-10-14T02:30:00Z');
    $remediate = Timelined::action($incident, $investigator, $host, '2026-10-14T03:00:00Z', '2026-10-14T03:00:00Z', ['purpose' => 'remediation']);
    $investigate = Timelined::action($incident, $investigator, $host, '2026-10-14T03:30:00Z', '2026-10-14T03:30:00Z', ['purpose' => 'investigation']);
    $other = Timelined::action($incident, $investigator, $host, '2026-10-14T04:00:00Z', '2026-10-14T04:00:00Z', ['purpose' => 'other']);
    $claim = Timelined::assertion($incident, $investigator, $host, '2026-10-14T05:00:00Z', '2026-10-14T05:00:00Z', ['type' => 'other', 'details' => ['label' => 'Insider']]);
    $lateral = Timelined::assertion($incident, $investigator, $host, '2026-10-14T06:00:00Z', '2026-10-14T06:00:00Z', ['type' => 'persistence']);

    $response = $api->get(Timelined::path($incident))->assertOk();
    $rows = Json::rows($response, 'data');
    $tracks = array_column($rows, 'track', 'reference');

    expect(array_column($rows, 'id'))->toContain($observation)
        ->and(Timelined::references($response))->toHaveCount(8)
        ->and(array_map(static fn (array $r): mixed => data_get($r, 'time.earliest'), $rows))->toBe([
            '2026-10-14T02:14:07+00:00', '2026-10-14T02:20:00+00:00', '2026-10-14T02:30:00+00:00', '2026-10-14T03:00:00+00:00',
            '2026-10-14T03:30:00+00:00', '2026-10-14T04:00:00+00:00', '2026-10-14T05:00:00+00:00', '2026-10-14T06:00:00+00:00',
        ])
        ->and($tracks[$assertion])->toBe('exfiltration')
        ->and($tracks[$contain])->toBe('defender')
        ->and($tracks[$remediate])->toBe('remediation')
        ->and($tracks[$investigate])->toBe('investigation')
        ->and($tracks[$other])->toBe('defender')
        ->and($tracks[$claim])->toBe('investigation')
        ->and($tracks[$lateral])->toBe('attacker')
        ->and($rows[0]['track'])->toBe('attacker')
        ->and($rows[0]['kind'])->toBe('observation')
        ->and($rows[0]['type'])->toBe('authentication')
        ->and($rows[0]['title'])->toBe('Authentication');
});

it('maps every Assertion type, Action purpose and OCSF category to a track', function (): void {
    foreach (AssertionType::cases() as $type) {
        expect(TrackMap::assertion($type))->toBeInstanceOf(Track::class);
    }
    foreach (ActionPurpose::cases() as $purpose) {
        expect(TrackMap::action($purpose))->toBeInstanceOf(Track::class);
    }
    expect(TrackMap::assertion(AssertionType::EntityState))->toBe(Track::Investigation)
        ->and(TrackMap::observation(Vendor::class(3002)))->toBe(Track::Attacker)
        ->and(TrackMap::observation(Vendor::class(2004)))->toBe(Track::Investigation)
        ->and(TrackMap::observation(Vendor::class(5009)))->toBe(Track::Investigation)
        ->and(TrackMap::observation(Vendor::class(7001)))->toBe(Track::Remediation)
        ->and(TrackMap::observation(null))->toBe(Track::Attacker);
});

it('draws uncertain intervals as ranges and lists unknown times apart, never at the import time', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $range = Timelined::assertion($incident, $investigator, $host, '2026-10-14T02:00:00Z', '2026-10-14T04:00:00Z');
    $openStart = Timelined::assertion($incident, $investigator, $host, null, '2026-10-14T05:00:00Z');
    $unknownAssertion = Timelined::assertion($incident, $investigator, $host, null, null);
    $unknownAction = Timelined::action($incident, $investigator, $host, null, null);

    $response = $api->get(Timelined::path($incident))->assertOk();
    $byReference = array_column(Json::rows($response, 'data'), null, 'reference');

    expect(array_keys($byReference))->toBe([$range, $openStart])
        ->and(data_get($byReference, "{$range}.time.earliest"))->toBe('2026-10-14T02:00:00+00:00')
        ->and(data_get($byReference, "{$range}.time.latest"))->toBe('2026-10-14T04:00:00+00:00')
        ->and(data_get($byReference, "{$openStart}.time.earliest"))->toBeNull()
        ->and(data_get($byReference, "{$openStart}.time.latest"))->toBe('2026-10-14T05:00:00+00:00')
        ->and(Timelined::references($response, 'unknown'))->toBe([$unknownAssertion, $unknownAction])
        ->and($response->json('unknown.0.time.earliest'))->toBeNull()
        ->and($response->json('unknown_truncated'))->toBeFalse();
});

it('applies Clock-skew Corrections to Observation times with a marker and leaves the stored time visible', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $item = Observed::evidence($incident, by: $investigator);
    $api->post(Observed::path($incident), Observed::body($item))->assertCreated();
    $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $item->reference, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'ran 4 minutes fast'])->assertCreated();

    $time = Json::row($api->get(Timelined::path($incident))->assertOk(), 'data.0.time');

    expect($time['earliest'])->toBe('2026-10-14T02:10:07+00:00')
        ->and($time['stored_earliest'])->toBe('2026-10-14T02:14:07+00:00')
        ->and($time['skew'])->toMatchArray(['offset_seconds' => -240, 'rationale' => 'ran 4 minutes fast']);
});

it('filters by Entity (counting merged Entities), kind, track, type, confidence, review status and time window', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $web = Asserted::host($investigator);
    $db = Asserted::host($investigator);
    $webClaim = Timelined::assertion($incident, $investigator, $web, '2026-10-14T01:00:00Z', '2026-10-14T01:00:00Z', ['assessment' => ['confidence' => 'unknown', 'rationale' => 'No idea.', 'method' => 'analyst']]);
    $dbClaim = Timelined::assertion($incident, $investigator, $db, '2026-10-14T02:00:00Z', '2026-10-14T02:00:00Z', ['type' => 'discovery']);
    $webAction = Timelined::action($incident, $investigator, $web, '2026-10-14T03:00:00Z', '2026-10-14T03:00:00Z');
    $dbAction = Timelined::action($incident, $investigator, $db, '2026-10-14T04:00:00Z', '2026-10-14T05:00:00Z', ['purpose' => 'remediation']);
    [$reviewer] = Reviewed::reviewer($incident);
    $revision = Json::string($api->get(Asserted::path($incident, "/{$dbClaim}")), 'revision.id');
    Reviewed::review($reviewer, $incident, $dbClaim, $revision)->assertCreated();

    $refs = fn (array $query): array => Timelined::references($api->get(Timelined::path($incident, $query))->assertOk());

    expect($refs(['entity' => $web->reference]))->toBe([$webClaim, $webAction])
        ->and($refs(['kind' => 'action']))->toBe([$webAction, $dbAction])
        ->and($refs(['track' => 'remediation']))->toBe([$dbAction])
        ->and($refs(['type' => 'discovery']))->toBe([$dbClaim])
        ->and($refs(['type' => 'containment']))->toBe([$webAction])
        ->and($refs(['confidence' => 'unknown']))->toBe([$webClaim])
        ->and($refs(['review_status' => 'reviewed']))->toBe([$dbClaim])
        ->and($refs(['review_status' => 'unreviewed']))->toBe([$webClaim])
        ->and($refs(['from' => '2026-10-14T02:30:00Z', 'to' => '2026-10-14T03:30:00Z']))->toBe([$webAction])
        ->and($refs(['from' => '2026-10-14T04:30:00Z']))->toBe([$dbAction])
        ->and($refs(['entity' => 'ENT-9999']))->toBe([]);

    $merged = Estate::register('WEB-OLD', Estate::identifier(IdentifierNamespace::Hostname, 'web-old'), $investigator);
    $oldClaim = Timelined::assertion($incident, $investigator, $merged, '2026-10-14T06:00:00Z', '2026-10-14T06:00:00Z');
    $api->post("/api/v1/entities/{$merged->reference}/merge", ['into' => $web->reference, 'based_on' => $merged->current_revision_id, 'reason' => 'Same machine'])->assertOk();
    expect($refs(['entity' => $web->reference]))->toBe([$webClaim, $webAction, $oldClaim])
        ->and($refs(['entity' => $merged->reference]))->toBe([$webClaim, $webAction, $oldClaim]);
});

it('gives every item the evidence it rests on, with the cited range, and withholds Restricted content', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $plain = Observed::evidence($incident, by: $investigator);
    $restricted = Observed::evidence($incident, "secret\n", $investigator, ['sensitivity' => 'restricted']);
    $shown = $api->post(Observed::path($incident), Observed::body($plain))->assertCreated();
    $hidden = $api->post(Observed::path($incident), Observed::body($restricted, ['event' => Observed::authentication('root'), 'evidence' => [['item' => $restricted->reference, 'reference' => 'lines:1-1']]]))->assertCreated();
    $host = Asserted::host($investigator);
    $assertion = Timelined::assertion($incident, $investigator, $host, '2026-10-14T02:20:00Z', '2026-10-14T02:20:00Z', ['links' => [Asserted::supports(Observation::query()->findOrFail(Json::string($shown, 'observation.id')))]]);
    $action = Timelined::action($incident, $investigator, $host, '2026-10-14T03:00:00Z', '2026-10-14T03:00:00Z', ['status' => 'verified', 'supporting_observations' => [Json::string($shown, 'observation.reference')]]);

    $rows = array_column(Json::rows($api->get(Timelined::path($incident))->assertOk(), 'data'), null, 'reference');
    $plainReference = Json::string($shown, 'observation.reference');

    expect($rows[$plainReference]['evidence'])->toBe([['observation' => $plainReference, 'evidence_item_id' => $plain->id, 'evidence_reference' => $plain->reference, 'reference' => 'lines:1-1']])
        ->and(data_get($rows, "{$assertion}.evidence.0.evidence_reference"))->toBe($plain->reference)
        ->and(data_get($rows, "{$action}.evidence.0.reference"))->toBe('lines:1-1');

    $operator = Api::as(Incidents::holding(Role::BlueTeamOperator, $incident));
    $seen = array_column(Json::rows($operator->get(Timelined::path($incident))->assertOk(), 'data'), null, 'reference');
    $hiddenReference = Json::string($hidden, 'observation.reference');
    expect($seen[$hiddenReference]['content_withheld'])->toBeTrue()
        ->and($seen[$hiddenReference]['title'])->toBeNull()
        ->and($seen[$plainReference]['content_withheld'])->toBeFalse()
        ->and($seen[$plainReference]['title'])->toBe('Authentication');
});

it('shows a Read-only stakeholder only what they may read, and refuses everyone else', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $host = Asserted::host($investigator);
    Api::as($investigator)->post(Observed::path($incident), Observed::body(Observed::evidence($incident, by: $investigator)))->assertCreated();
    $claim = Timelined::assertion($incident, $investigator, $host, '2026-10-14T02:20:00Z', '2026-10-14T02:20:00Z');
    Timelined::action($incident, $investigator, $host, '2026-10-14T03:00:00Z', '2026-10-14T03:00:00Z');

    $stakeholder = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));
    expect(Timelined::references($stakeholder->get(Timelined::path($incident))->assertOk()))->toBe([$claim]);

    Api::as(Incidents::holding(Role::Investigator, Incidents::create()))->get(Timelined::path($incident))->assertForbidden();
    Api::as(Principal::factory()->admin()->create())->get(Timelined::path($incident))->assertForbidden();
    $stakeholder->get(Timelined::path($incident, ['limit' => '0']))->assertUnprocessable();
});

it('shows the Incident as it was recorded at as_of', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $first = Timelined::assertion($incident, $investigator, $host, '2026-10-14T02:00:00Z', '2026-10-14T02:00:00Z');
    Reviewed::at('11:00:00');
    $created = $api->get(Asserted::path($incident, "/{$first}"))->assertOk();
    $api->patch(Asserted::path($incident, "/{$first}"), ['based_on' => Json::string($created, 'revision.id'), 'type' => 'execution', 'statement' => 'Moved', 'subject' => ['id' => $host->reference], 'occurred' => ['earliest' => '2026-10-14T08:00:00Z', 'latest' => '2026-10-14T08:00:00Z']])->assertOk();
    $later = Timelined::assertion($incident, $investigator, $host, '2026-10-14T09:00:00Z', '2026-10-14T09:00:00Z');

    $then = $api->get(Timelined::path($incident, ['as_of' => '2026-12-10T10:00:00Z']))->assertOk();
    expect(Timelined::references($then))->toBe([$first])
        ->and($then->json('data.0.time.earliest'))->toBe('2026-10-14T02:00:00+00:00');
    $now = $api->get(Timelined::path($incident))->assertOk();
    expect(Timelined::references($now))->toBe([$first, $later])
        ->and($now->json('data.0.time.earliest'))->toBe('2026-10-14T08:00:00+00:00');
});

it('pages with a cursor that never skips or repeats an item, and refuses a bad cursor', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $expected = [];
    foreach (['01', '02', '02', '03', '04'] as $hour) {
        $expected[] = Timelined::assertion($incident, $investigator, $host, "2026-10-14T{$hour}:00:00Z", "2026-10-14T{$hour}:00:00Z");
    }
    $unknown = Timelined::assertion($incident, $investigator, $host, null, null);

    $seen = [];
    $cursor = '';
    do {
        $page = $api->get(Timelined::path($incident, ['limit' => '2', ...($cursor === '' ? [] : ['cursor' => $cursor])]))->assertOk();
        $seen = [...$seen, ...Timelined::references($page)];
        expect(Timelined::references($page, 'unknown'))->toBe($seen === Timelined::references($page) ? [$unknown] : []);
        $next = $page->json('next_cursor');
        $cursor = is_string($next) ? $next : '';
    } while ($cursor !== '');

    expect($seen)->toBe($expected);
    $api->get(Timelined::path($incident, ['cursor' => 'garbage']))->assertUnprocessable()->assertJsonPath('code', 'cursor.invalid');
});

it('counts an Assertion about a Vulnerability Instance as about the Entity the Instance is on', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $instance = Vulnerable::instance($incident, $api, Vulnerable::register($api), $host);
    [$reference] = Vulnerable::propose($incident, $api, $instance, 'exposure', 'exposed');

    $listed = $api->get(Timelined::path($incident, ['entity' => $host->reference]))->assertOk();

    expect([...Timelined::references($listed), ...Timelined::references($listed, 'unknown')])->toContain($reference);
});

/**
 * An Incident whose stored order differs from its effective order: one fast-clock Item's Observations (an hour fast) fall among
 * the others, and an Assertion and an Action sit between them. Returns the references in effective order.
 *
 * @return array{Incident, Api, list<string>}
 */
function skewedTimeline(): array
{
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $fast = Observed::evidence($incident, by: $investigator);
    $steady = Observed::evidence($incident, by: $investigator);
    $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $fast->reference, 'offset_seconds' => -3600, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'an hour fast'])->assertCreated();
    $observe = static fn (EvidenceItem $item, string $at): string => Json::string($api->post(Observed::path($incident), Observed::body($item, ['occurred' => ['earliest' => "2026-10-14T{$at}Z", 'latest' => "2026-10-14T{$at}Z", 'source_timestamp' => 'Oct 14', 'source_timezone' => 'UTC', 'timezone_assumed' => false]]))->assertCreated(), 'observation.reference');

    // Stored 02:00 steady, 03:30 steady, 04:00 fast (really 03:00), 04:20 fast (really 03:20), 05:00 steady.
    $first = $observe($steady, '02:00:00');
    $laterSteady = $observe($steady, '03:30:00');
    $fastOne = $observe($fast, '04:00:00');
    $fastTwo = $observe($fast, '04:20:00');
    $last = $observe($steady, '05:00:00');
    $assertion = Timelined::assertion($incident, $investigator, $host, '2026-10-14T03:10:00Z', '2026-10-14T03:10:00Z');
    $action = Timelined::action($incident, $investigator, $host, '2026-10-14T03:25:00Z', '2026-10-14T03:25:00Z');

    return [$incident, $api, [$first, $fastOne, $assertion, $fastTwo, $action, $laterSteady, $last]];
}

it('places items by their corrected time across page boundaries, whatever the page size or read chunk', function (int $limit, int $chunk): void {
    config(['timeline.chunk' => $chunk]);
    [$incident, $api, $expected] = skewedTimeline();

    $seen = [];
    $cursor = '';
    do {
        $page = $api->get(Timelined::path($incident, ['limit' => (string) $limit, ...($cursor === '' ? [] : ['cursor' => $cursor])]))->assertOk();
        $references = Timelined::references($page);
        expect(count($references))->toBeLessThanOrEqual($limit);
        $seen = [...$seen, ...$references];
        $next = $page->json('next_cursor');
        $cursor = is_string($next) ? $next : '';
    } while ($cursor !== '');

    expect($seen)->toBe($expected);
})->with([
    'one at a time, one row per read' => [1, 1],
    'two at a time, one row per read' => [2, 1],
    'three at a time, two rows per read' => [3, 2],
    'everything in one page' => [200, 200],
]);

it('shows a page the same whether or not earlier pages were read, and a window by corrected time', function (): void {
    config(['timeline.chunk' => 1]);
    [$incident, $api, $expected] = skewedTimeline();

    $first = $api->get(Timelined::path($incident, ['limit' => '3']))->assertOk();
    $second = $api->get(Timelined::path($incident, ['limit' => '3', 'cursor' => Json::string($first, 'next_cursor')]))->assertOk();
    $again = $api->get(Timelined::path($incident, ['limit' => '3', 'cursor' => Json::string($first, 'next_cursor')]))->assertOk();
    $window = $api->get(Timelined::path($incident, ['from' => '2026-10-14T02:55:00Z', 'to' => '2026-10-14T03:15:00Z']))->assertOk();

    expect(Timelined::references($first))->toBe(array_slice($expected, 0, 3))
        ->and(Timelined::references($second))->toBe(array_slice($expected, 3, 3))
        ->and($again->json())->toBe($second->json())
        ->and(Timelined::references($window))->toBe([$expected[1], $expected[2]]);
});
