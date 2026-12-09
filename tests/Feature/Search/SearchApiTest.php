<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use App\Observations\Observation;
use App\Timeline\ObservationClasses;
use App\Timeline\Track;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;
use Tests\Support\Searched;
use Tests\Support\Timelined;

it('finds a record by display reference (any case) or UUID, and refuses an empty search', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $observation = Searched::observation($incident, $investigator, 'Login from the jump box');
    $assertion = Timelined::assertion($incident, $investigator, $host, null, null);
    $evidence = Observed::evidence($incident, by: $investigator, overrides: ['original_path' => '/var/log/other.log']);

    $hit = Json::row($api->get(Searched::path(['q' => strtolower($observation)]))->assertOk(), 'data.0');

    expect($hit['kind'])->toBe('observation')
        ->and($hit['reference'])->toBe($observation)
        ->and($hit['matched'])->toBe('reference')
        ->and($hit['title'])->toBe('Login from the jump box')
        ->and($hit['incident_reference'])->toBe($incident->reference)
        ->and(Searched::references($api->get(Searched::path(['q' => $assertion]))))->toBe([$assertion])
        ->and(Searched::references($api->get(Searched::path(['q' => $evidence->reference]))))->toBe([$evidence->reference])
        ->and(Searched::references($api->get(Searched::path(['q' => $incident->reference]))))->toBe([$incident->reference])
        ->and(Searched::references($api->get(Searched::path(['q' => $host->reference]))))->toBe([$host->reference])
        ->and(Searched::references($api->get(Searched::path(['q' => Observation::query()->where('incident_id', $incident->id)->firstOrFail()->id]))))->toBe([$observation])
        ->and(Searched::references($api->get(Searched::path(['q' => 'OBS-99999']))))->toBe([]);

    $api->get('/api/v1/search')->assertUnprocessable()->assertJsonPath('code', 'search.empty');
    $api->get(Searched::path(['q' => '   ']))->assertUnprocessable();
});

it('searches Observation summaries and fields, Assertion statements and Evidence names, ranked, matching whole tokens', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $bySummary = Searched::observation($incident, $investigator, 'Kerberoasting attempt against the domain controller');
    $byEvent = Searched::observation($incident, $investigator, 'A login', ['event' => Observed::authentication('kerberoast-svc', '198.51.100.23')]);
    $byFields = Searched::observation($incident, $investigator, 'Raw line', ['source_fields' => ['raw' => 'sshd accepted kerberoast key']]);
    $unrelated = Searched::observation($incident, $investigator, 'Nothing to see');
    $assertion = Timelined::assertion($incident, $investigator, $host, null, null, ['statement' => 'The actor kerberoasted service accounts']);
    $evidence = Observed::evidence($incident, by: $investigator, overrides: ['original_path' => '/var/log/kerberoast-dump.txt']);

    $refs = static fn (array $q): array => Searched::references($api->get(Searched::path($q))->assertOk());

    expect($refs(['q' => 'kerberoast']))->toEqualCanonicalizing([$byEvent, $byFields, $evidence->reference])
        ->and($refs(['q' => 'kerberoasting']))->toBe([$bySummary])
        ->and($refs(['q' => 'kerberoasted']))->toBe([$assertion])
        ->and($refs(['q' => '198.51.100.23']))->toBe([$byEvent])
        ->and($refs(['q' => 'Kerberoasting domain']))->toBe([$bySummary])
        ->and($refs(['q' => 'kerberoasting OR kerberoasted']))->toEqualCanonicalizing([$bySummary, $assertion])
        ->and($refs(['q' => '"domain controller"']))->toBe([$bySummary])
        ->and($refs(['q' => 'kerberoasting -domain']))->toBe([])
        ->and($refs(['q' => 'no-such-token-anywhere']))->toBe([])
        ->and($refs(['q' => '!!! &&']))->toBe([])
        ->and($refs(['q' => 'kerberoast', 'kind' => 'observation']))->toEqualCanonicalizing([$byEvent, $byFields])
        ->and($refs(['q' => 'nothing']))->toBe([$unrelated]);

    $summaryFirst = $refs(['q' => 'kerberoasting OR kerberoast']);
    expect($summaryFirst[0])->toBe($bySummary);
});

it('looks up an Entity by identifier at a time, following merges, and lists what links to it', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $old = Estate::register('OLD-OWNER', Estate::identifier(IdentifierNamespace::Ip, '10.9.9.9', null, '2026-10-01T00:00:00Z'));
    $new = Estate::register('NEW-OWNER', Estate::identifier(IdentifierNamespace::Ip, '10.9.9.9', '2026-10-01T00:00:00Z', null));
    $linked = Searched::observation($incident, $investigator, 'Beacon seen', ['entities' => [['entity' => $new->reference, 'role' => 'source']]]);
    $claim = Timelined::assertion($incident, $investigator, $new, null, null);
    $elsewhere = Searched::observation($incident, $investigator, 'Unlinked noise');

    $at = static fn (string $when): array => Searched::references($api->get(Searched::path(['namespace' => 'ip', 'identifier' => '10.9.9.9', 'at' => $when]))->assertOk());

    expect($at('2026-09-01T00:00:00Z'))->toBe([$old->reference])
        ->and($at('2026-11-01T00:00:00Z'))->toEqualCanonicalizing([$new->reference, $linked, $claim])
        ->and($at('2026-11-01T00:00:00Z'))->not->toContain($elsewhere);
    expect(Json::row($api->get(Searched::path(['namespace' => 'ip', 'identifier' => '10.9.9.9', 'at' => '2026-11-01T00:00:00Z'])), 'data.0')['matched'])->toBe('identifier');

    $mergedAway = Estate::register('SPARE', Estate::identifier(IdentifierNamespace::Hostname, 'spare-1'));
    $api->post("/api/v1/entities/{$mergedAway->reference}/merge", ['into' => $new->reference, 'based_on' => $mergedAway->current_revision_id, 'reason' => 'Same machine'])->assertOk();
    $viaMerged = Searched::observation($incident, $investigator, 'Seen on the spare', ['entities' => [['entity' => $mergedAway->reference]]]);

    expect(Searched::references($api->get(Searched::path(['namespace' => 'hostname', 'identifier' => 'SPARE-1']))))->toEqualCanonicalizing([$new->reference, $linked, $claim, $viaMerged])
        ->and(Searched::references($api->get(Searched::path(['namespace' => 'ip', 'identifier' => '10.200.0.1']))))->toBe([])
        ->and(Searched::references($api->get(Searched::path(['namespace' => 'ip', 'identifier' => '10.9.9.9', 'kind' => 'entity', 'at' => '2026-11-01T00:00:00Z']))))->toBe([$new->reference]);
    $api->get(Searched::path(['namespace' => 'ip', 'identifier' => 'not-an-ip']))->assertUnprocessable();
    $api->get(Searched::path(['identifier' => '10.9.9.9']))->assertUnprocessable();
});

it('filters by Incident, Entity (counting merged ones), kind and type', function (): void {
    $mine = Incidents::create('Mine');
    $other = Incidents::create('Other');
    $investigator = Incidents::holding(Role::Investigator, $mine);
    Incidents::grant($investigator, $other, Role::Investigator);
    $api = Api::as($investigator);
    $web = Asserted::host($investigator);
    $db = Asserted::host($investigator);
    $webObs = Searched::observation($mine, $investigator, 'Persistence on web', ['entities' => [['entity' => $web->reference]]]);
    $dbObs = Searched::observation($mine, $investigator, 'Persistence on db', ['entities' => [['entity' => $db->reference]]]);
    $otherObs = Searched::observation($other, $investigator, 'Persistence elsewhere');
    $webClaim = Timelined::assertion($mine, $investigator, $web, null, null, ['statement' => 'Persistence via cron', 'type' => 'persistence']);
    $webAction = Timelined::action($mine, $investigator, $web, null, null);

    $refs = static fn (array $q): array => Searched::references($api->get(Searched::path($q))->assertOk());

    expect($refs(['q' => 'persistence']))->toEqualCanonicalizing([$webObs, $dbObs, $otherObs, $webClaim])
        ->and($refs(['q' => 'persistence', 'incident' => $other->reference]))->toBe([$otherObs])
        ->and($refs(['q' => 'persistence', 'incident' => 'INC-99999']))->toBe([])
        ->and($refs(['q' => 'persistence', 'entity' => $web->reference]))->toEqualCanonicalizing([$webObs, $webClaim])
        ->and($refs(['entity' => $web->reference]))->toEqualCanonicalizing([$webObs, $webClaim, $webAction])
        ->and($refs(['entity' => $web->reference, 'kind' => 'action']))->toBe([$webAction])
        ->and($refs(['q' => 'persistence', 'kind' => 'assertion']))->toBe([$webClaim])
        ->and($refs(['q' => 'persistence', 'type' => 'persistence']))->toBe([$webClaim])
        ->and($refs(['entity' => $web->reference, 'type' => 'authentication']))->toBe([$webObs])
        ->and($refs(['entity' => $web->reference, 'type' => 'containment']))->toBe([$webAction])
        ->and($refs(['entity' => $web->reference, 'type' => 'discovery']))->toBe([])
        ->and($refs(['entity' => 'ENT-99999']))->toBe([]);

    $api->post("/api/v1/entities/{$db->reference}/merge", ['into' => $web->reference, 'based_on' => $db->current_revision_id, 'reason' => 'Same machine'])->assertOk();
    expect($refs(['entity' => $db->reference]))->toEqualCanonicalizing([$webObs, $dbObs, $webClaim, $webAction]);
});

it('filters by interval overlap using the skew-corrected Observation time', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $item = Observed::evidence($incident, by: $investigator);
    $skewed = Json::string($api->post(Observed::path($incident), Observed::body($item, ['summary' => 'Skewed clock', 'entities' => [['entity' => $host->reference]]]))->assertCreated(), 'observation.reference');
    $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $item->reference, 'offset_seconds' => -3600, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'an hour fast'])->assertCreated();
    $claim = Timelined::assertion($incident, $investigator, $host, '2026-10-14T04:00:00Z', '2026-10-14T05:00:00Z');
    $action = Timelined::action($incident, $investigator, $host, '2026-10-14T06:00:00Z', '2026-10-14T06:30:00Z');
    $unknown = Timelined::assertion($incident, $investigator, $host, null, null);

    $refs = static fn (array $q): array => Searched::references($api->get(Searched::path(['entity' => $host->reference, ...$q]))->assertOk());

    // Stored 02:14:07, corrected 01:14:07.
    expect($refs(['from' => '2026-10-14T01:00:00Z', 'to' => '2026-10-14T01:30:00Z']))->toBe([$skewed])
        ->and($refs(['from' => '2026-10-14T02:00:00Z', 'to' => '2026-10-14T02:30:00Z']))->toBe([])
        ->and($refs(['from' => '2026-10-14T04:30:00Z', 'to' => '2026-10-14T06:00:00Z']))->toEqualCanonicalizing([$claim, $action])
        ->and($refs(['from' => '2026-10-14T05:00:00Z']))->toEqualCanonicalizing([$claim, $action])
        ->and($refs(['to' => '2026-10-14T03:00:00Z']))->toBe([$skewed])
        ->and($refs(['from' => '2000-01-01T00:00:00Z']))->not->toContain($unknown);
    $api->get(Searched::path(['entity' => $host->reference, 'from' => '2026-10-14T05:00:00Z', 'to' => '2026-10-14T04:00:00Z']))->assertUnprocessable();
});

it('filters Assertions by confidence, Disposition and review status', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $host = Asserted::host($investigator);
    $observation = Asserted::observation($incident, $investigator);
    $supported = Timelined::assertion($incident, $investigator, $host, null, null, ['statement' => 'Supported claim', 'links' => [Asserted::supports($observation)], 'assessment' => ['confidence' => 'high', 'rationale' => 'Seen.', 'method' => 'analyst']]);
    $hypothesis = Timelined::assertion($incident, $investigator, $host, null, null, ['statement' => 'Unreviewed hunch']);
    [$reviewer] = Reviewed::reviewer($incident);
    $revision = Json::string($api->get(Asserted::path($incident, "/{$supported}")), 'revision.id');
    Reviewed::review($reviewer, $incident, $supported, $revision)->assertCreated();

    $refs = static fn (array $q): array => Searched::references($api->get(Searched::path(['entity' => $host->reference, ...$q]))->assertOk());

    expect($refs(['confidence' => 'high']))->toBe([$supported])
        ->and($refs(['disposition' => 'accepted']))->toBe([$supported])
        ->and($refs(['disposition' => 'proposed']))->toBe([$hypothesis])
        ->and($refs(['review_status' => 'reviewed']))->toBe([$supported])
        ->and($refs(['review_status' => 'unreviewed']))->toBe([$hypothesis])
        ->and($refs(['review_status' => 'unreviewed', 'disposition' => 'accepted']))->toBe([])
        ->and($refs(['review_status' => 'unreviewed', 'incident' => $incident->reference]))->toBe([$hypothesis]);

    $hit = Json::row($api->get(Searched::path(['q' => $supported])), 'data.0');
    expect($hit['confidence'])->toBe('high')->and($hit['disposition'])->toBe('accepted')->and($hit['review_status'])->toBe('reviewed');
});

it('pages by a keyset cursor without repeating or skipping, and never reports a total', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $made = [];
    foreach (range(1, 5) as $n) {
        $made[] = Searched::observation($incident, $investigator, "Pageable record {$n}");
    }

    $seen = [];
    $cursor = null;
    do {
        $page = $api->get(Searched::path(['q' => 'pageable', 'limit' => 2, ...($cursor === null ? [] : ['cursor' => $cursor])]))->assertOk();
        array_push($seen, ...Searched::references($page));
        $cursor = $page->json('next_cursor');
        expect($page->json())->not->toHaveKey('total')->and($page->json())->not->toHaveKey('count');
    } while ($cursor !== null);

    expect($seen)->toEqualCanonicalizing($made)->and(array_unique($seen))->toHaveCount(5);
    $api->get(Searched::path(['q' => 'pageable', 'cursor' => 'garbage']))->assertUnprocessable()->assertJsonPath('code', 'cursor.invalid');
    $api->get(Searched::path(['q' => 'pageable', 'limit' => 500]))->assertUnprocessable();
});

it('finds every match however many candidates a PHP-side filter has to skip first', function (): void {
    config(['search.chunk' => 2]);
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $fast = Observed::evidence($incident, by: $investigator);
    $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $fast->reference, 'offset_seconds' => -3600, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'an hour fast'])->assertCreated();
    $skewed = [];
    $steady = [];
    foreach (range(1, 5) as $n) {
        $skewed[] = Json::string($api->post(Observed::path($incident), Observed::body($fast, ['summary' => "Skewed record {$n}"]))->assertCreated(), 'observation.reference');
    }
    foreach (range(1, 3) as $n) {
        $steady[] = Searched::observation($incident, $investigator, "Steady record {$n}");
    }
    $window = ['from' => '2026-10-14T02:00:00Z', 'to' => '2026-10-14T02:30:00Z'];

    $seen = [];
    $cursor = null;
    do {
        $page = $api->get(Searched::path(['kind' => 'observation', 'incident' => $incident->reference, 'limit' => 2, ...$window, ...($cursor === null ? [] : ['cursor' => $cursor])]))->assertOk();
        array_push($seen, ...Searched::references($page));
        $cursor = $page->json('next_cursor');
    } while ($cursor !== null);

    expect($seen)->toBe($steady)->and($skewed)->toHaveCount(5);
});

it('narrows Observations by OCSF class name and Track in the query', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    Searched::observation($incident, $investigator, 'Login');
    $count = static fn (?Track $track, ?string $type): int => ($narrow = ObservationClasses::for($track, $type)) === null ? Observation::query()->count() : tap(Observation::query(), $narrow->narrow(...))->count();

    expect($count(null, null))->toBe(1)
        ->and($count(null, 'authentication'))->toBe(1)
        ->and($count(null, 'other'))->toBe(0)
        ->and($count(Track::Attacker, null))->toBe(1)
        ->and($count(Track::Remediation, null))->toBe(0)
        ->and($count(Track::Attacker, 'file_activity'))->toBe(0);
});

it('pages ranked text results one at a time in the same order as one big page', function (): void {
    config(['search.chunk' => 2]);
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    foreach (['quokka', 'quokka quokka quokka', 'quokka quokka', 'quokka and much else besides quokka here', 'quokka'] as $summary) {
        Searched::observation($incident, $investigator, $summary);
    }
    $whole = Searched::references($api->get(Searched::path(['q' => 'quokka', 'limit' => 50]))->assertOk());

    $paged = [];
    $cursor = null;
    do {
        $page = $api->get(Searched::path(['q' => 'quokka', 'limit' => 1, ...($cursor === null ? [] : ['cursor' => $cursor])]))->assertOk();
        array_push($paged, ...Searched::references($page));
        $cursor = $page->json('next_cursor');
    } while ($cursor !== null);

    expect($whole)->toHaveCount(5)->and($paged)->toBe($whole);
});
