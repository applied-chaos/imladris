<?php

declare(strict_types=1);

use App\Incidents\Role;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Json;
use Tests\Support\Reviewed;
use Tests\Support\Stated;

it('links a coverage State Assertion once and lists it in the Briefing apart from other Assertions, with its review state', function (): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $file = Asserted::host();
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $links = Investigated::of($incident, $created, '/links');
    [$coverage, $revision] = Stated::propose($incident, $api, $file, 'coverage', 'investigated_no_evidence');
    $plain = $api->post(Asserted::path($incident), Asserted::body($file))->assertCreated();

    $first = $api->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $coverage])->assertCreated();
    $again = $api->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $coverage])->assertOk();
    $api->post($links, ['kind' => 'assertion', 'assertion' => $plain->json('reference')])->assertCreated();
    $before = $api->get(Investigated::of($incident, $created, '/briefing'))->assertOk();
    [$reviewer] = Reviewed::reviewer($incident);
    Reviewed::review($reviewer, $incident, $coverage, $revision)->assertCreated();
    $after = $api->get(Investigated::of($incident, $created, '/briefing'))->assertOk();

    expect($first->json('kind'))->toBe('coverage_state_assertion')
        ->and($again->json('id'))->toBe($first->json('id'))
        ->and(Json::column($before, 'reference', 'coverage'))->toBe([$coverage])
        ->and(Json::column($before, 'reference', 'assertions'))->toBe([$plain->json('reference')])
        ->and($before->json('coverage.0.revision.details'))->toEqual(['dimension' => 'coverage', 'value' => 'investigated_no_evidence'])
        ->and($before->json('coverage.0.disposition'))->toBe('proposed')
        ->and($after->json('coverage.0.disposition'))->toBe('accepted')
        ->and($after->json('coverage.0.review_status'))->toBe('reviewed');
});

it('refuses to link as coverage anything but a coverage State Assertion of the same Incident', function (string $type, string $dimension, string $value): void {
    $incident = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $file = Asserted::host();
    $links = Investigated::of($incident, $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated(), '/links');
    $reference = $type === 'entity_state'
        ? Stated::propose($incident, $api, $file, $dimension, $value)[0]
        : Json::string($api->post(Asserted::path($incident), Asserted::body($file))->assertCreated(), 'reference');

    $api->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $reference])->assertUnprocessable()->assertJsonValidationErrors(['assertion']);
})->with([
    'another dimension' => ['entity_state', 'containment', 'contained'],
    'another type' => ['execution', '', ''],
]);

it('refuses a coverage link to an Assertion of another Incident or to none', function (): void {
    $incident = Incidents::create();
    $other = Incidents::create();
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $file = Asserted::host();
    $links = Investigated::of($incident, $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated(), '/links');
    [$foreign] = Stated::propose($other, Api::as(Incidents::holding(Role::Investigator, $other)), $file, 'coverage', 'in_progress');

    $api->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $foreign])->assertUnprocessable()->assertJsonValidationErrors(['assertion']);
    $api->post($links, ['kind' => 'coverage_state_assertion'])->assertUnprocessable()->assertJsonValidationErrors(['assertion']);
});

it('lets an Agent in an open Run link coverage, once per retry key', function (): void {
    $incident = Incidents::create();
    $investigator = Api::as(Incidents::holding(Role::Investigator, $incident));
    $file = Asserted::host();
    $links = Investigated::of($incident, $investigator->post(Investigated::path($incident), Investigated::body($file))->assertCreated(), '/links');
    $agent = Agents::create('coverage-bot');
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);
    $client = Agents::api($agent)->inRun($run->id);
    $reference = Json::string($client->idempotent('p1')->post(Asserted::path($incident), Stated::body($file, 'coverage', 'in_progress'))->assertCreated(), 'reference');

    $client->idempotent('l1')->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $reference])->assertCreated();
    $client->idempotent('l1')->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $reference])->assertCreated();
    Agents::api($agent)->idempotent('l2')->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $reference])->assertUnprocessable()->assertJsonPath('code', 'run.required');
});
