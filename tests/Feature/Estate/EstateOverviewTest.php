<?php

declare(strict_types=1);

use App\Entities\EntityKind;
use App\Entities\IdentifierNamespace;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;
use Tests\Support\Stated;

/** @return array{Incident, Api} a new Incident and an Investigator's client */
function estateInvestigator(): array
{
    $incident = Incidents::create();

    return [$incident, Api::as(Incidents::holding(Role::Investigator, $incident))];
}

/**
 * @param  TestResponse<Response>  $overview
 * @return list<string> the names of the Entities listed, in order
 */
function estateNames(TestResponse $overview): array
{
    return array_map(static function (array $row): string {
        $entity = $row['entity'];
        assert(is_array($entity) && is_string($entity['name']));

        return $entity['name'];
    }, Json::rows($overview, 'data'));
}

it('reads unknown for every dimension with no accepted State Assertion, and never reads no-evidence as clean', function (): void {
    [$incident, $api] = estateInvestigator();
    $bare = Asserted::host();
    $searched = Asserted::host();
    Stated::accepted($incident, $api, $searched, 'compromise', 'investigated_no_evidence');

    $overview = $api->get(Stated::PATH)->assertOk();

    expect(Json::column($overview, 'dimension', 'data.0.states'))->toBe(['compromise', 'containment', 'remediation', 'coverage']);
    foreach (['compromise', 'containment', 'remediation', 'coverage'] as $dimension) {
        expect(Stated::cell($overview, $bare, $dimension))->toMatchArray(['value' => 'unknown', 'current' => null, 'pending' => []]);
    }
    expect(Stated::cell($overview, $searched, 'compromise')['value'])->toBe('investigated_no_evidence')
        ->and(Stated::cell($overview, $searched, 'compromise')['value'])->not->toBe('not_compromised')
        ->and(Stated::cell($overview, $searched, 'containment')['value'])->toBe('unknown');
});

it('shows a proposal apart and leaves the dimension unknown until a Reviewer accepts it', function (): void {
    [$incident, $api] = estateInvestigator();
    $host = Asserted::host();
    [$reference, $revision] = Stated::propose($incident, $api, $host, 'compromise', 'confirmed');

    $before = Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'compromise');
    [$reviewer] = Reviewed::reviewer($incident);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    $after = Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'compromise');

    expect($before['value'])->toBe('unknown')
        ->and($before['current'])->toBeNull()
        ->and($before['pending'])->toHaveCount(1)
        ->and(Stated::pending($before)[0])->toMatchArray(['reference' => $reference, 'value' => 'confirmed', 'disposition' => 'proposed', 'review_status' => 'unreviewed', 'incident' => $incident->reference])
        ->and($after['value'])->toBe('confirmed')
        ->and($after['current'])->toMatchArray(['reference' => $reference, 'value' => 'confirmed', 'disposition' => 'accepted', 'review_status' => 'reviewed'])
        ->and($after['pending'])->toBe([]);
});

it('takes the latest accepted State Assertion per dimension and keeps the dimensions independent', function (): void {
    [$incident, $api] = estateInvestigator();
    $host = Asserted::host();
    Reviewed::at('09:00:00');
    Stated::accepted($incident, $api, $host, 'compromise', 'suspected');
    Reviewed::at('10:00:00');
    $later = Stated::accepted($incident, $api, $host, 'compromise', 'confirmed');
    Reviewed::at('11:00:00');
    Stated::accepted($incident, $api, $host, 'containment', 'contained');
    [$refuted, $refutedRevision] = Stated::propose($incident, $api, $host, 'compromise', 'not_compromised');
    [$reviewer] = Reviewed::reviewer($incident);
    Reviewed::review($reviewer, $incident, $refuted, $refutedRevision, 'refute')->assertCreated();

    $overview = $api->get(Stated::PATH)->assertOk();

    expect(Stated::cell($overview, $host, 'compromise')['value'])->toBe('confirmed')
        ->and(Stated::cell($overview, $host, 'compromise')['current'])->toMatchArray(['reference' => $later])
        ->and(Stated::cell($overview, $host, 'compromise')['pending'])->toBe([])
        ->and(Stated::cell($overview, $host, 'containment')['value'])->toBe('contained')
        ->and(Stated::cell($overview, $host, 'remediation')['value'])->toBe('unknown');
});

it('keeps an accepted State Assertion current but marked stale, and pending, when its support is retracted, until it is reviewed again', function (): void {
    [$incident, $api] = estateInvestigator();
    $host = Asserted::host();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $observation = Asserted::observation($incident, $investigator);
    Reviewed::at('09:00:00');
    [$reference, $revision] = Stated::propose($incident, $api, $host, 'compromise', 'confirmed', ['links' => [Asserted::supports($observation)]]);
    [$reviewer] = Reviewed::reviewer($incident);
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    expect(Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'compromise')['value'])->toBe('confirmed');

    Reviewed::at('10:00:00');
    $api->post(Observed::path($incident, "/{$observation->reference}/retraction"), ['reason' => 'timezone misread'])->assertCreated();
    $stale = Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'compromise');

    expect($stale['value'])->toBe('confirmed')
        ->and(data_get($stale, 'current.review_status'))->toBe('stale')
        ->and(Stated::pending($stale)[0])->toMatchArray(['reference' => $reference, 'disposition' => 'accepted', 'review_status' => 'stale']);

    Reviewed::at('11:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision, 'accept', 'Reassessed without the retracted log.')->assertCreated();
    expect(Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'compromise')['value'])->toBe('confirmed');
});

it('ignores withdrawn State Assertions', function (): void {
    [$incident, $api] = estateInvestigator();
    $host = Asserted::host();
    [$reference, $revision] = Stated::propose($incident, $api, $host, 'coverage', 'in_progress');
    $api->post(Asserted::path($incident, "/{$reference}/withdraw"), ['based_on' => $revision])->assertOk();

    $cell = Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'coverage');

    expect($cell['value'])->toBe('unknown')->and($cell['pending'])->toBe([]);
});

it('follows a merge: a State Assertion about the merged Entity counts for the one it was merged into', function (): void {
    [$incident, $api] = estateInvestigator();
    $keep = Estate::register('KEEP-01', Estate::identifier(IdentifierNamespace::Hostname, 'keep-01'));
    $gone = Estate::register('GONE-01', Estate::identifier(IdentifierNamespace::Hostname, 'gone-01'));
    Stated::accepted($incident, $api, $gone, 'compromise', 'confirmed');
    $admin = Incidents::holding(Role::Investigator, $incident);
    $revisionId = Json::string(Api::as($admin)->get("/api/v1/entities/{$gone->reference}")->assertOk(), 'revision_id');
    Api::as($admin)->post("/api/v1/entities/{$gone->reference}/merge", ['into' => $keep->reference, 'based_on' => $revisionId, 'reason' => 'Same machine'])->assertOk();

    $overview = $api->get(Stated::PATH)->assertOk();

    expect(Stated::cell($overview, $keep, 'compromise')['value'])->toBe('confirmed')
        ->and(estateNames($overview))->toBe(['KEEP-01']);
});

it('counts only Incidents the caller may read, and can narrow to one Incident', function (): void {
    [$incident, $api] = estateInvestigator();
    [$other] = estateInvestigator();
    $both = Principal::factory()->create();
    Incidents::grant($both, $incident, Role::Investigator);
    Incidents::grant($both, $other, Role::Investigator);
    $host = Asserted::host();
    Stated::accepted($incident, $api, $host, 'compromise', 'confirmed');
    Stated::accepted($other, Api::as(Incidents::holding(Role::Investigator, $other)), $host, 'containment', 'contained');

    $mine = $api->get(Stated::PATH)->assertOk();
    $all = Api::as($both)->get(Stated::PATH)->assertOk();
    $narrowed = Api::as($both)->get(Stated::PATH.'?incident='.$other->reference)->assertOk();

    expect(Stated::cell($mine, $host, 'compromise')['value'])->toBe('confirmed')
        ->and(Stated::cell($mine, $host, 'containment')['value'])->toBe('unknown')
        ->and(Stated::cell($all, $host, 'containment')['value'])->toBe('contained')
        ->and(Stated::cell($narrowed, $host, 'compromise')['value'])->toBe('unknown')
        ->and(Stated::cell($narrowed, $host, 'containment')['value'])->toBe('contained');
    $api->get(Stated::PATH.'?incident='.$other->reference)->assertForbidden();
});

it('filters by Entity kind, text, a dimension value (unknown included) and pending proposals', function (): void {
    [$incident, $api] = estateInvestigator();
    $confirmed = Estate::register('WEB-01', Estate::identifier(IdentifierNamespace::Hostname, 'web-01'));
    $quiet = Estate::register('WEB-02', Estate::identifier(IdentifierNamespace::Hostname, 'web-02'));
    Estate::register('Billing', Estate::identifier(IdentifierNamespace::Hostname, 'billing'), kind: EntityKind::Application);
    Stated::accepted($incident, $api, $confirmed, 'compromise', 'confirmed');
    Stated::propose($incident, $api, $quiet, 'coverage', 'in_progress');
    $names = static fn (string $query): array => estateNames($api->get(Stated::PATH.$query)->assertOk());

    expect($names('?kind=application'))->toBe(['Billing'])
        ->and($names('?q=web-0'))->toBe(['WEB-01', 'WEB-02'])
        ->and($names('?compromise=confirmed'))->toBe(['WEB-01'])
        ->and($names('?compromise=unknown&q=web'))->toBe(['WEB-02'])
        ->and($names('?pending=1'))->toBe(['WEB-02']);
    $api->get(Stated::PATH.'?compromise=contained')->assertUnprocessable();
});

it('answers in a fixed number of queries however many Entities there are', function (): void {
    [$incident, $api] = estateInvestigator();
    $hosts = [];
    foreach (range(1, 3) as $n) {
        $hosts[] = Asserted::host();
    }
    foreach ($hosts as $host) {
        Stated::accepted($incident, $api, $host, 'compromise', 'suspected');
    }
    $count = static function () use ($api): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $api->get(Stated::PATH)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };
    $small = $count();
    foreach (range(1, 9) as $n) {
        Stated::accepted($incident, $api, Asserted::host(), 'containment', 'partially_contained');
    }

    expect($count())->toBe($small);
});

it('needs entity.read on some Incident and pages with a cursor', function (): void {
    [, $api] = estateInvestigator();
    foreach (range(1, 3) as $n) {
        Asserted::host();
    }

    $first = $api->get(Stated::PATH.'?limit=2')->assertOk();
    $second = $api->get(Stated::PATH.'?limit=2&cursor='.Json::string($first, 'next_cursor'))->assertOk();

    expect(Json::rows($first, 'data'))->toHaveCount(2)
        ->and(Json::rows($second, 'data'))->toHaveCount(1)
        ->and($second->json('next_cursor'))->toBeNull();
    Api::as(Principal::factory()->create())->get(Stated::PATH)->assertForbidden();
});

it('marks a conflict, with both readings, when Incidents disagree on a dimension, and not when they agree', function (): void {
    [$first, $api] = estateInvestigator();
    [$second] = estateInvestigator();
    $both = Principal::factory()->create();
    Incidents::grant($both, $first, Role::Investigator);
    Incidents::grant($both, $second, Role::Investigator);
    $host = Asserted::host();
    Reviewed::at('09:00:00');
    $old = Stated::accepted($first, $api, $host, 'compromise', 'confirmed');
    Reviewed::at('10:00:00');
    $new = Stated::accepted($second, Api::as(Incidents::holding(Role::Investigator, $second)), $host, 'compromise', 'not_compromised');
    Reviewed::at('11:00:00');
    Stated::accepted($first, $api, $host, 'containment', 'contained');
    Stated::accepted($second, Api::as(Incidents::holding(Role::Investigator, $second)), $host, 'containment', 'contained');

    $all = Api::as($both)->get(Stated::PATH)->assertOk();
    $compromise = Stated::cell($all, $host, 'compromise');

    expect($compromise['value'])->toBe('not_compromised')
        ->and($compromise['current'])->toMatchArray(['reference' => $new])
        ->and(Stated::cell($all, $host, 'containment')['conflicts'])->toBe([]);
    $conflicts = $compromise['conflicts'];
    assert(is_array($conflicts) && is_array($conflicts[0]));
    expect($conflicts)->toHaveCount(1)->and($conflicts[0])->toMatchArray(['reference' => $old, 'value' => 'confirmed']);
    expect(Stated::cell($api->get(Stated::PATH)->assertOk(), $host, 'compromise')['conflicts'])->toBe([]);
});
