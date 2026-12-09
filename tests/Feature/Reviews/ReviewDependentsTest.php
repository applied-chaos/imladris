<?php

declare(strict_types=1);

use App\Incidents\Role;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;

function dependentsShow(Api $api, $incident, string $reference): array
{
    return $api->get(Asserted::path($incident, "/{$reference}"))->assertOk()->json();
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
    expect(dependentsShow($api, $incident, $reference)['review_status'])->toBe('reviewed');

    Reviewed::at('11:00:00');
    $api->post(Observed::path($incident, "/{$observation->reference}/retraction"), ['reason' => 'timezone misread'])->assertCreated();

    $shown = dependentsShow($api, $incident, $reference);
    expect($shown['review_status'])->toBe('stale')
        ->and($shown['disposition'])->toBe('accepted')
        ->and($shown['support_changes'][0])->toMatchArray(['kind' => 'retraction', 'reference' => $observation->reference, 'detail' => 'timezone misread', 'after_review' => true])
        ->and($shown['independent_support'])->toMatchArray(['evidence_objects' => 0, 'supporting_observations' => 0]);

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
    expect($shown['review_status'])->toBe('reviewed')->and($shown['support_changes'][0]['after_review'])->toBeFalse();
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

    expect(dependentsShow($api, $incident, $a)['review_status'])->toBe('reviewed')
        ->and(dependentsShow($api, $incident, $b)['review_status'])->toBe('stale')
        ->and(dependentsShow($api, $incident, $b)['support_changes'][0])->toMatchArray(['kind' => 'refutation', 'reference' => $a, 'after_review' => true])
        ->and(dependentsShow($api, $incident, $c)['review_status'])->toBe('stale');

    Reviewed::at('12:00:00');
    foreach ([[$b, $bRevision], [$c, $cRevision]] as [$reference, $revision]) {
        Reviewed::review($reviewer, $incident, $reference, $revision)->assertCreated();
    }
    $api->post(Observed::path($incident, "/{$observation->reference}/retraction"), ['reason' => 'late'])->assertCreated();

    expect(dependentsShow($api, $incident, $c)['review_status'])->toBe('stale')
        ->and(array_column(dependentsShow($api, $incident, $c)['support_changes'], 'kind'))->toBe(['refutation', 'retraction']);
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
    expect($shown['review_status'])->toBe('stale')
        ->and($shown['support_changes'][0])->toMatchArray(['kind' => 'clock_skew', 'reference' => $item->reference, 'after_review' => true]);
});
