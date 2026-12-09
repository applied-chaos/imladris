<?php

declare(strict_types=1);

use App\Entities\IdentifierNamespace;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Observations\ClockSkew\ClockSkewCorrection;
use App\Observations\Observation;
use Illuminate\Support\Facades\DB;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;

function skewPath(Incident $incident, string $suffix = ''): string
{
    return "/api/v1/incidents/{$incident->reference}/clock-skew-corrections{$suffix}";
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function fastClock(string $source, array $overrides = []): array
{
    return ['source' => $source, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'ran 4 minutes fast', ...$overrides];
}

it('shows corrected times with a marker on an Observation citing a corrected Evidence Item and leaves stored values alone', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.id');
    $stored = Observation::query()->findOrFail($observation);

    $api->post(skewPath($incident), fastClock($item->reference))->assertCreated()->assertJsonPath('offset_seconds', -240)->assertJsonPath('source', $item->reference);

    $shown = $api->get(Observed::path($incident, '/'.$stored->reference))->assertOk();
    expect($shown->json('time.earliest'))->toBe('2026-10-14T02:14:07+00:00')
        ->and($shown->json('time.effective_earliest'))->toBe('2026-10-14T02:10:07+00:00')
        ->and($shown->json('time.effective_latest'))->toBe('2026-10-14T02:10:07+00:00')
        ->and($shown->json('time.skew.offset_seconds'))->toBe(-240)
        ->and($shown->json('time.skew.rationale'))->toBe('ran 4 minutes fast');
    $row = Observation::query()->findOrFail($observation);
    expect($row->occurred_earliest?->toIso8601String())->toBe('2026-10-14T02:14:07+00:00');
    expect($api->get(Observed::path($incident))->json('data.0.time.effective_earliest'))->toBe('2026-10-14T02:10:07+00:00');
});

it('applies an Entity correction to Observations linking it as their source, not as a target', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $web = Estate::register('WEB-03', Estate::identifier(IdentifierNamespace::Hostname, 'web-03'), $investigator);
    $source = $api->post(Observed::path($incident), Observed::body($item, ['entities' => [['entity' => $web->reference, 'role' => 'source']]]))->assertCreated();
    $target = $api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('root'), 'entities' => [['entity' => $web->reference, 'role' => 'target']]]))->assertCreated();

    $api->post(skewPath($incident), fastClock($web->reference))->assertCreated();

    expect($api->get(Observed::path($incident, '/'.Json::string($source, 'observation.reference')))->json('time.skew.offset_seconds'))->toBe(-240)
        ->and($api->get(Observed::path($incident, '/'.Json::string($target, 'observation.reference')))->json('time.skew'))->toBeNull()
        ->and($api->get(Observed::path($incident, '/'.Json::string($target, 'observation.reference')))->json('time.effective_earliest'))->toBe('2026-10-14T02:14:07+00:00');
});

it('leaves an Observation alone when its time is outside the window or unknown', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $api->post(skewPath($incident), fastClock($item->reference, ['valid_until' => '2026-10-14T02:14:07Z']))->assertCreated();
    $edge = $api->post(Observed::path($incident), Observed::body($item))->assertCreated();
    $unknown = $api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('root'), 'occurred' => ['source_timestamp' => 'sometime']]))->assertCreated();

    expect($edge->json('observation.time.skew'))->toBeNull()
        ->and($edge->json('observation.time.effective_earliest'))->toBe('2026-10-14T02:14:07+00:00')
        ->and($unknown->json('observation.time.effective_earliest'))->toBeNull()
        ->and($unknown->json('observation.time.skew'))->toBeNull();
});

it('shifts both ends of an interval', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $api->post(skewPath($incident), fastClock($item->reference, ['offset_seconds' => 3600]))->assertCreated();

    $response = $api->post(Observed::path($incident), Observed::body($item, ['occurred' => ['earliest' => '2026-10-14T02:00:00Z', 'latest' => '2026-10-14T03:00:00Z']]))->assertCreated();

    expect($response->json('observation.time.effective_earliest'))->toBe('2026-10-14T03:00:00+00:00')
        ->and($response->json('observation.time.effective_latest'))->toBe('2026-10-14T04:00:00+00:00');
});

it('revises a correction, refuses a stale version and revokes it, all audited', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $created = $api->post(skewPath($incident), fastClock($item->reference))->assertCreated();
    $id = Json::string($created, 'id');

    $revised = $api->patch(skewPath($incident, "/{$id}"), ['version' => 1, 'offset_seconds' => -300])->assertOk();
    expect($revised->json('offset_seconds'))->toBe(-300)->and($revised->json('version'))->toBe(2);
    $api->patch(skewPath($incident, "/{$id}"), ['version' => 1, 'offset_seconds' => -1])->assertConflict()->assertJsonPath('current.offset_seconds', -300);
    $api->delete(skewPath($incident, "/{$id}?version=2"))->assertNoContent();

    expect(Json::rows($api->get(skewPath($incident)), 'data'))->toHaveCount(0)
        ->and(DB::table('audit_log')->where('entity_type', 'clock_skew_corrections')->orderBy('sequence')->pluck('action')->all())->toBe(['created', 'updated', 'deleted']);
    $shown = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.id');
    expect(Observation::query()->findOrFail($shown)->occurred_earliest?->toIso8601String())->toBe('2026-10-14T02:14:07+00:00');
});

it('refuses an overlapping window on the same source, a bad window and a source outside the Incident', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $other = Observed::evidence(Incidents::create());
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $api->post(skewPath($incident), fastClock($item->reference))->assertCreated();

    $api->post(skewPath($incident), fastClock($item->reference, ['valid_from' => '2026-10-31T00:00:00Z', 'valid_until' => '2026-12-01T00:00:00Z']))->assertUnprocessable();
    $api->post(skewPath($incident), fastClock($item->reference, ['valid_from' => '2026-11-01T00:00:00Z', 'valid_until' => '2026-12-01T00:00:00Z']))->assertCreated();
    $api->post(skewPath($incident), fastClock($item->reference, ['valid_from' => '2026-12-01T00:00:00Z', 'valid_until' => '2026-12-01T00:00:00Z']))->assertUnprocessable();
    $api->post(skewPath($incident), fastClock($item->reference, ['rationale' => ' ']))->assertUnprocessable();
    $api->post(skewPath($incident), fastClock($item->reference, ['offset_seconds' => 0]))->assertUnprocessable();
    $api->post(skewPath($incident), fastClock($other->reference))->assertUnprocessable();
    $api->post(skewPath($incident), fastClock('ENT-99999'))->assertUnprocessable();
    expect(ClockSkewCorrection::query()->count())->toBe(2);
});

it('lets only an Investigator record corrections but any reader list them', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    Api::as(Incidents::holding(Role::Investigator, $incident))->post(skewPath($incident), fastClock($item->reference))->assertCreated();

    foreach ([Role::Reviewer, Role::Agent, Role::ReadOnlyStakeholder] as $role) {
        Api::as(Incidents::holding($role, $incident))->post(skewPath($incident), [])->assertForbidden();
    }
    Api::as(Incidents::holding(Role::Reviewer, $incident))->get(skewPath($incident))->assertOk()->assertJsonCount(1, 'data');
    Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get(skewPath($incident))->assertForbidden();
});

it('corrects each end of an interval by its own window and marks the Observation partly corrected when only one end is covered', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $api = Api::as(Incidents::holding(Role::Investigator, $incident));
    $api->post(skewPath($incident), fastClock($item->reference, ['offset_seconds' => 3600, 'valid_from' => '2026-10-14T00:00:00Z', 'valid_until' => '2026-10-14T02:30:00Z']))->assertCreated();
    $api->post(skewPath($incident), fastClock($item->reference, ['offset_seconds' => 7200, 'valid_from' => '2026-10-14T02:30:00Z', 'valid_until' => '2026-10-14T03:30:00Z', 'rationale' => 'second window']))->assertCreated();

    $straddle = $api->post(Observed::path($incident), Observed::body($item, ['occurred' => ['earliest' => '2026-10-14T02:00:00Z', 'latest' => '2026-10-14T03:00:00Z']]))->assertCreated();
    expect($straddle->json('observation.time.effective_earliest'))->toBe('2026-10-14T03:00:00+00:00')
        ->and($straddle->json('observation.time.effective_latest'))->toBe('2026-10-14T05:00:00+00:00')
        ->and($straddle->json('observation.time.skew.partial'))->toBeFalse();

    $edge = $api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('edge'), 'occurred' => ['earliest' => '2026-10-14T03:00:00Z', 'latest' => '2026-10-14T04:00:00Z']]))->assertCreated();
    expect($edge->json('observation.time.effective_earliest'))->toBe('2026-10-14T04:00:00+00:00')
        ->and($edge->json('observation.time.effective_latest'))->toBe('2026-10-14T05:00:00+00:00')
        ->and($edge->json('observation.time.skew.partial'))->toBeTrue()
        ->and($edge->json('observation.time.skew.offset_seconds'))->toBe(7200);

    $whole = $api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('whole'), 'occurred' => ['earliest' => '2026-10-14T02:35:00Z', 'latest' => '2026-10-14T02:45:00Z']]))->assertCreated();
    expect($whole->json('observation.time.skew.partial'))->toBeFalse();
    $timeline = $api->get('/api/v1/incidents/'.$incident->reference.'/timeline')->assertOk();
    expect(collect(Json::rows($timeline, 'data'))->firstWhere('reference', Json::string($edge, 'observation.reference')))->toHaveKey('time.skew.partial');
});

it('records the Agent Run that wrote a correction', function (): void {
    $incident = Incidents::create();
    $item = Observed::evidence($incident);
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Investigator);
    $run = Agents::openRun($agent);

    $human = Api::as(Incidents::holding(Role::Investigator, $incident))->post(skewPath($incident), fastClock($item->reference, ['valid_from' => '2026-11-02T00:00:00Z', 'valid_until' => '2026-11-03T00:00:00Z']))->assertCreated();
    $made = Agents::api($agent)->inRun($run->id)->idempotent('skew')->post(skewPath($incident), fastClock($item->reference))->assertCreated();

    expect($made->json('agent_run_id'))->toBe($run->id)->and($human->json('agent_run_id'))->toBeNull();
});
