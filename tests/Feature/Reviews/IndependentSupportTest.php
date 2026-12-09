<?php

declare(strict_types=1);

use App\Evidence\EvidenceItem;
use App\Incidents\Incident;
use App\Incidents\Role;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Reviewed;

/** @return array<string, string> a supports link to a new Observation citing `$item` */
function supportFrom(Api $api, Incident $incident, EvidenceItem $item, string $user): array
{
    $reference = Json::string($api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication($user)]))->assertCreated(), 'observation.reference');

    return ['relation' => 'supports', 'observation' => $reference];
}

it('counts distinct Evidence Objects, not Observations, and warns when high confidence rests on one', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $log = Observed::evidence($incident, by: $investigator);
    $other = Observed::evidence($incident, "different bytes\n", $investigator);
    $assessment = ['confidence' => 'high', 'rationale' => 'Two lines agree.', 'method' => 'analyst'];

    $one = $api->post(Asserted::path($incident), Asserted::body(Asserted::host(), ['links' => [supportFrom($api, $incident, $log, 'a'), supportFrom($api, $incident, $log, 'b')], 'assessment' => $assessment]))->assertCreated();
    expect($one->json('independent_support'))->toBe(['evidence_objects' => 1, 'supporting_observations' => 2, 'single_source' => true]);

    $two = $api->post(Asserted::path($incident), Asserted::body(Asserted::host(), ['links' => [supportFrom($api, $incident, $log, 'c'), supportFrom($api, $incident, $other, 'd')], 'assessment' => $assessment]))->assertCreated();
    expect($two->json('independent_support'))->toBe(['evidence_objects' => 2, 'supporting_observations' => 2, 'single_source' => false]);

    $medium = $api->post(Asserted::path($incident), Asserted::body(Asserted::host(), ['links' => [supportFrom($api, $incident, $log, 'e')], 'assessment' => [...$assessment, 'confidence' => 'medium']]))->assertCreated();
    expect($medium->json('independent_support.single_source'))->toBeFalse();
});

it('counts the Evidence Objects behind supporting Assertions too, and ignores contradicting and retracted support', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $log = Observed::evidence($incident, by: $investigator);
    $other = Observed::evidence($incident, "different bytes\n", $investigator);
    $third = Observed::evidence($incident, "third bytes\n", $investigator);
    [$inner, $innerRevision] = Reviewed::propose($incident, $api, [supportFrom($api, $incident, $other, 'x')]);

    $retracted = supportFrom($api, $incident, $third, 'gone');
    $contradicts = [...supportFrom($api, $incident, $third, 'against'), 'relation' => 'contradicts'];
    $response = $api->post(Asserted::path($incident), Asserted::body(Asserted::host(), ['links' => [supportFrom($api, $incident, $log, 'y'), Reviewed::supportsAssertion($inner), $retracted, $contradicts]]))->assertCreated();
    $api->post(Observed::path($incident, "/{$retracted['observation']}/retraction"), ['reason' => 'wrong'])->assertCreated();

    $shown = $api->get(Asserted::path($incident, '/'.Json::string($response, 'reference')))->assertOk();
    expect($shown->json('independent_support'))->toBe(['evidence_objects' => 2, 'supporting_observations' => 2, 'single_source' => false]);
});

it('counts a Derived Item as the original it came from, so derivatives of one source are not independent', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $original = Observed::evidence($incident, by: $investigator);
    $derived = Observed::evidence($incident, "parsed copy\n", $investigator, ['derived_from' => $original->reference]);
    $again = Observed::evidence($incident, "another parse\n", $investigator, ['derived_from' => $derived->reference]);
    $assessment = ['confidence' => 'high', 'rationale' => 'Three views agree.', 'method' => 'analyst'];

    $made = $api->post(Asserted::path($incident), Asserted::body(Asserted::host(), ['links' => [supportFrom($api, $incident, $original, 'a'), supportFrom($api, $incident, $derived, 'b'), supportFrom($api, $incident, $again, 'c')], 'assessment' => $assessment]))->assertCreated();

    expect($made->json('independent_support'))->toBe(['evidence_objects' => 1, 'supporting_observations' => 3, 'single_source' => true]);
});
