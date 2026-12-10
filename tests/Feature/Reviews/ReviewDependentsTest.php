<?php

declare(strict_types=1);

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Support\Scalar;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;

/** @return TestResponse<Response> */
function dependentsShow(Api $api, Incident $incident, string $reference): TestResponse
{
    return $api->get(Asserted::path($incident, "/{$reference}"))->assertOk();
}

it('flags an Assertion stale when an Observation behind it is retracted after its Review, and lists the change', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $observation = Asserted::observation($incident, $investigator);
    [$reference, $revision] = Reviewed::propose($incident, $api, [Asserted::supports($observation)]);

    Reviewed::at('10:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    expect(dependentsShow($api, $incident, $reference)->json('review_status'))->toBe('reviewed');

    Reviewed::at('11:00:00');
    $api->post(Observed::path($incident, "/{$observation->reference}/retraction"), ['reason' => 'timezone misread'])->assertCreated();

    $shown = dependentsShow($api, $incident, $reference);
    expect($shown->json('review_status'))->toBe('stale')
        ->and($shown->json('disposition'))->toBe('accepted')
        ->and($shown->json('support_changes.0'))->toMatchArray(['kind' => 'retraction', 'reference' => $observation->reference, 'detail' => 'timezone misread', 'after_review' => true])
        ->and($shown->json('independent_support'))->toMatchArray(['evidence_objects' => 0, 'supporting_observations' => 0]);

    Reviewed::at('12:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision, 'dispute', 'Support is gone.')->assertCreated()->assertJsonPath('assertion.review_status', 'reviewed');
});

it('does not flag a Retraction that came before the Review but still lists it', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $observation = Asserted::observation($incident, $investigator);
    [$reference, $revision] = Reviewed::propose($incident, $api, [Asserted::supports($observation)]);

    Reviewed::at('10:00:00');
    $api->post(Observed::path($incident, "/{$observation->reference}/retraction"), ['reason' => 'wrong host'])->assertCreated();
    Reviewed::at('11:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    $shown = dependentsShow($api, $incident, $reference);
    expect($shown->json('review_status'))->toBe('reviewed')->and($shown->json('support_changes.0.after_review'))->toBeFalse();
});

it('flags dependents down the whole chain when a Retraction or a refutation happens upstream', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $observation = Asserted::observation($incident, $investigator);
    [$a, $aRevision] = Reviewed::propose($incident, $api, [Asserted::supports($observation)]);
    [$b, $bRevision] = Reviewed::propose($incident, $api, [Reviewed::supportsAssertion($a)]);
    [$c, $cRevision] = Reviewed::propose($incident, $api, [Reviewed::supportsAssertion($b)]);

    Reviewed::at('10:00:00');
    foreach ([[$a, $aRevision], [$b, $bRevision], [$c, $cRevision]] as [$reference, $revision]) {
        Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    }

    Reviewed::at('11:00:00');
    Reviewed::review($reviewer, $incident, $a, $aRevision, 'refute', 'Disproved by the vendor.')->assertCreated();

    expect(dependentsShow($api, $incident, $a)->json('review_status'))->toBe('reviewed')
        ->and(dependentsShow($api, $incident, $b)->json('review_status'))->toBe('stale')
        ->and(dependentsShow($api, $incident, $b)->json('support_changes.0'))->toMatchArray(['kind' => 'refutation', 'reference' => $a, 'after_review' => true])
        ->and(dependentsShow($api, $incident, $c)->json('review_status'))->toBe('stale');

    Reviewed::at('12:00:00');
    foreach ([[$b, $bRevision], [$c, $cRevision]] as [$reference, $revision]) {
        Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    }
    $api->post(Observed::path($incident, "/{$observation->reference}/retraction"), ['reason' => 'late'])->assertCreated();

    expect(dependentsShow($api, $incident, $c)->json('review_status'))->toBe('stale')
        ->and(dependentsShow($api, $incident, $c)->json('support_changes.*.kind'))->toBe(['refutation', 'retraction']);
});

it('flags an Assertion stale when a Clock-skew Correction now applies to an Observation behind it', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $item = Observed::evidence($incident, by: $investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.reference');
    [$reference, $revision] = Reviewed::propose($incident, $api, [['relation' => 'supports', 'observation' => $observation]]);

    Reviewed::at('10:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    Reviewed::at('11:00:00');
    $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $item->reference, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'ran 4 minutes fast'])->assertCreated();

    $shown = dependentsShow($api, $incident, $reference);
    expect($shown->json('review_status'))->toBe('stale')
        ->and($shown->json('support_changes.0'))->toMatchArray(['kind' => 'clock_skew', 'reference' => $item->reference, 'after_review' => true]);
});

it('flags an Assertion stale when a Clock-skew Correction behind it is removed after its Review', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $item = Observed::evidence($incident, by: $investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.reference');
    $correction = $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $item->reference, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'ran 4 minutes fast'])->assertCreated();
    [$reference, $revision] = Reviewed::propose($incident, $api, [['relation' => 'supports', 'observation' => $observation]]);
    Reviewed::at('10:00:00');
    Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();

    Reviewed::at('11:00:00');
    $api->delete("/api/v1/incidents/{$incident->reference}/clock-skew-corrections/".Json::string($correction, 'id').'?version='.Scalar::int($correction->json('version')))->assertSuccessful();

    $shown = dependentsShow($api, $incident, $reference);
    expect($shown->json('review_status'))->toBe('stale')
        ->and(Json::column($shown, 'kind', 'support_changes'))->toContain('clock_skew');
});
