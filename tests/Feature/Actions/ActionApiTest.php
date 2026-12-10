<?php

declare(strict_types=1);

use App\Actions\Action;
use App\Actions\ActionStatus;
use App\Entities\Entity;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Tests\Support\Acted;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Incidents;
use Tests\Support\Json;
use Tests\Support\Observed;
use Tests\Support\Purged;

use function Pest\Laravel\travel;

/**
 * An Incident, an Investigator holding that Role on it, and an Entity to act on.
 *
 * @return array{Incident, Principal, Entity}
 */
function actionScene(): array
{
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);

    return [$incident, $investigator, Acted::server('WEB-03', $investigator)];
}

it('records an Action with actor, targets, time, purpose and outcome, and shows it at Revision 1', function (): void {
    [$incident, $investigator, $web] = actionScene();

    $response = Api::as($investigator)->post(Acted::path($incident), Acted::body($web, [
        'status' => 'completed',
        'outcome' => 'Switch port disabled',
        'occurred' => ['earliest' => '2026-10-14T03:00:00Z', 'latest' => '2026-10-14T03:05:00Z', 'source_timestamp' => 'about 3am'],
        'reason' => 'Containment ordered by the incident lead',
    ]))->assertCreated();

    expect($response->json())->toMatchArray([
        'summary' => 'Isolate WEB-03 from the network',
        'actor' => 'SOC on-call',
        'purpose' => 'containment',
        'status' => 'completed',
        'outcome' => 'Switch port disabled',
        'occurred_earliest' => '2026-10-14T03:00:00+00:00',
        'occurred_latest' => '2026-10-14T03:05:00+00:00',
        'source_timestamp' => 'about 3am',
        'revision_number' => 1,
        'recorded_by' => $investigator->username,
        'reason' => 'Containment ordered by the incident lead',
        'incident_reference' => $incident->reference,
        'next_statuses' => ['verified', 'failed'],
        'verification_unsupported' => false,
    ])
        ->and($response->json('reference'))->toStartWith('ACT-')
        ->and($response->json('targets.0'))->toMatchArray(['reference' => $web->reference, 'name' => 'WEB-03', 'kind' => 'server']);
});

it('keeps an unknown time unknown', function (): void {
    [$incident, $investigator, $web] = actionScene();

    $response = Api::as($investigator)->post(Acted::path($incident), Acted::body($web))->assertCreated();

    expect($response->json('occurred_earliest'))->toBeNull()
        ->and($response->json('occurred_latest'))->toBeNull()
        ->and($response->json('outcome'))->toBeNull();
});

it('lets Blue-team operators and Investigators record, and refuses every other Role', function (Role $role, bool $may): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as(Incidents::holding($role, $incident));

    $response = $api->post(Acted::path($incident), Acted::body($web));

    $may ? $response->assertCreated() : $response->assertForbidden();
})->with([
    'investigator' => [Role::Investigator, true],
    'blue team operator' => [Role::BlueTeamOperator, true],
    'reviewer' => [Role::Reviewer, false],
    'agent' => [Role::Agent, false],
    'read-only stakeholder' => [Role::ReadOnlyStakeholder, false],
]);

it('lets the Roles that read Actions list them and keeps read-only stakeholders out', function (): void {
    [$incident, $investigator, $web] = actionScene();
    Api::as($investigator)->post(Acted::path($incident), Acted::body($web))->assertCreated();

    Api::as(Incidents::holding(Role::Reviewer, $incident))->get(Acted::path($incident))->assertOk()->assertJsonCount(1, 'data');
    Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident))->get(Acted::path($incident))->assertForbidden();
    Api::as(Principal::factory()->create())->get(Acted::path($incident))->assertForbidden();
});

it('refuses a status that cannot follow the current one, naming what can', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $action = $api->post(Acted::path($incident), Acted::body($web))->assertCreated();

    $response = $api->patch(Acted::path($incident, '/'.Json::string($action, 'reference')), [
        ...Acted::body($web, ['status' => 'verified']),
        'based_on' => Json::string($action, 'revision_id'),
        'reason' => 'skipping ahead',
    ])->assertUnprocessable();

    expect($response->json('code'))->toBe('action.invalid_transition')
        ->and($response->json('message'))->toContain('planned cannot become verified')->toContain('attempted, completed, failed, cancelled');
});

it('moves an Action along planned, attempted, completed and verified, with a Revision for each', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body(Observed::evidence($incident)))->assertCreated(), 'observation.reference');
    $action = $api->post(Acted::path($incident), Acted::body($web))->assertCreated();
    $path = Acted::path($incident, '/'.Json::string($action, 'reference'));

    $current = $action;
    foreach ([['attempted', []], ['completed', []], ['verified', [$observation]]] as [$status, $supporting]) {
        $current = $api->patch($path, [
            ...Acted::body($web, ['status' => $status, 'supporting_observations' => $supporting]),
            'based_on' => Json::string($current, 'revision_id'),
            'reason' => "now {$status}",
        ])->assertOk();
    }

    expect($current->json('status'))->toBe('verified')
        ->and($current->json('revision_number'))->toBe(4)
        ->and($current->json('supporting.0.reference'))->toBe($observation);
    $history = $api->get("{$path}/revisions")->assertOk();
    expect(Json::column($history, 'status', 'data'))->toBe(['verified', 'completed', 'attempted', 'planned'])
        ->and($history->json('data.0.supporting'))->toBe([$observation])
        ->and($history->json('data.0.targets'))->toBe([$web->reference]);
});

it('needs a supporting Observation to verify, whether recording or revising', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);

    $api->post(Acted::path($incident), Acted::body($web, ['status' => 'verified']))->assertUnprocessable()
        ->assertJsonPath('errors.supporting_observations.0', fn (string $m): bool => str_contains($m, 'supporting Observation'));

    $observation = Json::string($api->post(Observed::path($incident), Observed::body(Observed::evidence($incident)))->assertCreated(), 'observation.reference');
    $api->post(Acted::path($incident), Acted::body($web, ['status' => 'verified', 'supporting_observations' => [$observation]]))->assertCreated();
});

it('refuses supporting Observations of another Incident, retracted ones and unknown ones, each by pointer', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $other = Incidents::create();
    $api = Api::as($investigator);
    $foreign = Json::string(Api::as(Incidents::holding(Role::Investigator, $other))->post(Observed::path($other), Observed::body(Observed::evidence($other)))->assertCreated(), 'observation.reference');
    $wrong = Json::string($api->post(Observed::path($incident), Observed::body(Observed::evidence($incident)))->assertCreated(), 'observation.reference');
    $api->post(Observed::path($incident, "/{$wrong}/retraction"), ['reason' => 'misread'])->assertCreated();

    $response = $api->post(Acted::path($incident), Acted::body($web, ['supporting_observations' => [$foreign, $wrong, 'OBS-9999']]))->assertUnprocessable();

    $errors = Json::row($response, 'errors');
    expect(array_keys($errors))->toBe(['supporting_observations.0', 'supporting_observations.1', 'supporting_observations.2'])
        ->and($errors['supporting_observations.1'])->toBe(["{$wrong} has been retracted and cannot support an Action."]);
});

it('flags a verified Action whose every supporting Observation was retracted later', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body(Observed::evidence($incident)))->assertCreated(), 'observation.reference');
    $action = $api->post(Acted::path($incident), Acted::body($web, ['status' => 'verified', 'supporting_observations' => [$observation]]))->assertCreated();
    $path = Acted::path($incident, '/'.Json::string($action, 'reference'));
    expect($action->json('verification_unsupported'))->toBeFalse();

    $api->post(Observed::path($incident, "/{$observation}/retraction"), ['reason' => 'misread'])->assertCreated();

    $shown = $api->get($path)->assertOk();
    expect($shown->json('verification_unsupported'))->toBeTrue()
        ->and($shown->json('status'))->toBe('verified')
        ->and($shown->json('supporting.0.retraction.reason'))->toBe('misread');
});

it('shows supporting Observation times corrected for clock skew', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $item = Observed::evidence($incident);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body($item))->assertCreated(), 'observation.reference');
    $api->post("/api/v1/incidents/{$incident->reference}/clock-skew-corrections", ['source' => $item->reference, 'offset_seconds' => -240, 'valid_from' => '2026-10-01T00:00:00Z', 'valid_until' => '2026-11-01T00:00:00Z', 'rationale' => 'fast'])->assertCreated();

    $action = $api->post(Acted::path($incident), Acted::body($web, ['status' => 'verified', 'supporting_observations' => [$observation]]))->assertCreated();

    expect($action->json('supporting.0.time.effective_earliest'))->toBe('2026-10-14T02:10:07+00:00')
        ->and($action->json('supporting.0.time.skew.offset_seconds'))->toBe(-240);
});

it('refuses an unknown target, no targets and a time that ends before it starts', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);

    $api->post(Acted::path($incident), Acted::body($web, ['targets' => [$web->reference, 'ENT-9999']]))->assertUnprocessable()->assertJsonPath('errors', ['targets.1' => ['No such Entity: ENT-9999.']]);
    $api->post(Acted::path($incident), Acted::body($web, ['targets' => []]))->assertUnprocessable()->assertJsonValidationErrors('targets');
    $api->post(Acted::path($incident), Acted::body($web, ['occurred' => ['earliest' => '2026-10-14T03:05:00Z', 'latest' => '2026-10-14T03:00:00Z']]))->assertUnprocessable()->assertJsonValidationErrors('occurred.latest');
    $api->post(Acted::path($incident), Acted::body($web, ['purpose' => 'attack']))->assertUnprocessable()->assertJsonValidationErrors('purpose');
});

it('stores a target once however often it is named', function (): void {
    [$incident, $investigator, $web] = actionScene();

    $response = Api::as($investigator)->post(Acted::path($incident), Acted::body($web, ['targets' => [$web->reference, $web->id]]))->assertCreated();

    expect($response->json('targets'))->toHaveCount(1)
        ->and(DB::table('action_targets')->count())->toBe(1);
});

it('refuses a change based on an older Revision and returns the current Action', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $first = $api->post(Acted::path($incident), Acted::body($web))->assertCreated();
    $path = Acted::path($incident, '/'.Json::string($first, 'reference'));
    $change = fn (string $status) => $api->patch($path, [...Acted::body($web, ['status' => $status]), 'based_on' => Json::string($first, 'revision_id'), 'reason' => 'r']);
    $change('attempted')->assertOk();

    $stale = $change('cancelled')->assertConflict();

    expect($stale->json('code'))->toBe('version.stale')
        ->and($stale->json('current.status'))->toBe('attempted')
        ->and($stale->json('current.revision_number'))->toBe(2);
});

it('requires a reason to revise but not to record', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $action = $api->post(Acted::path($incident), Acted::body($web))->assertCreated();

    $api->patch(Acted::path($incident, '/'.Json::string($action, 'reference')), [...Acted::body($web, ['status' => 'attempted']), 'based_on' => Json::string($action, 'revision_id')])
        ->assertUnprocessable()->assertJsonValidationErrors('reason');
});

it('shows the Action as it was recorded at an earlier time', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    travel(-2)->hours();
    $first = $api->post(Acted::path($incident), Acted::body($web, ['summary' => 'Block the IP']))->assertCreated();
    $path = Acted::path($incident, '/'.Json::string($first, 'reference'));
    travel(1)->hours();
    $api->patch($path, [...Acted::body($web, ['summary' => 'Block the IP range']), 'based_on' => Json::string($first, 'revision_id'), 'reason' => 'wider'])->assertOk();
    travel(30)->minutes();

    $then = $api->get($path.'?as_of='.rawurlencode(now()->subMinutes(45)->toIso8601String()))->assertOk();
    $before = $api->get($path.'?as_of='.rawurlencode(now()->subHours(3)->toIso8601String()));

    expect($then->json('summary'))->toBe('Block the IP')->and($then->json('revision_number'))->toBe(1)
        ->and($api->get($path)->json('summary'))->toBe('Block the IP range');
    $before->assertNotFound()->assertJsonPath('code', 'action.not_yet_recorded');
});

it('filters an Incident’s Actions by status, purpose and Entity, counting Entities merged into the one asked for', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $db = Acted::server('DB-02', $investigator);
    $api = Api::as($investigator);
    $api->post(Acted::path($incident), Acted::body($web, ['summary' => 'one']))->assertCreated();
    $api->post(Acted::path($incident), Acted::body($web, ['summary' => 'two', 'status' => 'attempted', 'purpose' => 'remediation']))->assertCreated();
    $api->post(Acted::path($incident), Acted::body($db, ['summary' => 'three', 'purpose' => 'investigation']))->assertCreated();
    $twin = Acted::server('DB-02 old name', $investigator, 'db02-old');
    $api->post(Acted::path($incident), Acted::body($twin, ['summary' => 'four']))->assertCreated();
    $api->post("/api/v1/entities/{$twin->reference}/merge", ['into' => $db->reference, 'based_on' => $twin->current_revision_id, 'reason' => 'same machine'])->assertOk();

    $summaries = fn (string $query) => Json::column($api->get(Acted::path($incident).$query)->assertOk(), 'summary', 'data');

    expect($summaries(''))->toBe(['one', 'two', 'three', 'four'])
        ->and($summaries('?status=attempted'))->toBe(['two'])
        ->and($summaries('?purpose=investigation'))->toBe(['three'])
        ->and($summaries("?entity={$web->reference}"))->toBe(['one', 'two'])
        ->and($summaries("?entity={$db->reference}"))->toBe(['three', 'four'])
        ->and($summaries('?entity=ENT-9999'))->toBe([]);
    $four = Json::row($api->get(Acted::path($incident))->assertOk(), 'data.3');
    expect($four['targets'])->toBe([['id' => $db->id, 'reference' => $db->reference, 'name' => 'DB-02', 'kind' => 'server']]);
});

it('lists the Actions on an Entity across Incidents, only from those the caller can read', function (): void {
    [$mine, $investigator, $web] = actionScene();
    $theirs = Incidents::create();
    Api::as($investigator)->post(Acted::path($mine), Acted::body($web, ['summary' => 'mine']))->assertCreated();
    Api::as(Incidents::holding(Role::BlueTeamOperator, $theirs))->post(Acted::path($theirs), Acted::body($web, ['summary' => 'theirs']))->assertCreated();

    $response = Api::as($investigator)->get("/api/v1/entities/{$web->reference}/actions")->assertOk();

    expect(Json::column($response, 'summary', 'data'))->toBe(['mine']);
});

it('finds an Action by id or reference only inside its own Incident', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $other = Incidents::create();
    $api = Api::as($investigator);
    $action = $api->post(Acted::path($incident), Acted::body($web))->assertCreated();
    $otherApi = Api::as(Incidents::holding(Role::Investigator, $other));

    $api->get(Acted::path($incident, '/'.Json::string($action, 'id')))->assertOk();
    $otherApi->get(Acted::path($other, '/'.Json::string($action, 'reference')))->assertNotFound();
});

it('audits every Revision and registers the Action tables with the Incident', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $action = $api->post(Acted::path($incident), Acted::body($web))->assertCreated();
    $api->patch(Acted::path($incident, '/'.Json::string($action, 'reference')), [...Acted::body($web, ['status' => 'attempted']), 'based_on' => Json::string($action, 'revision_id'), 'reason' => 'go'])->assertOk();

    $rows = DB::table('audit_log')->where('entity_type', 'actions')->where('entity_id', Json::string($action, 'id'))->orderBy('sequence')->pluck('action')->all();
    $export = Api::as(Principal::factory()->admin()->create())->get("/api/v1/incidents/{$incident->reference}/audit-export")->assertOk();

    expect($rows)->toBe(['created', 'updated'])
        ->and(array_values(array_unique(Json::column($export, 'entity_type', 'data'))))->toContain('actions');
});

it('records an Agent’s Action only inside a Run, naming the Run on the Revision', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::BlueTeamOperator);
    $run = Agents::openRun($agent);

    Agents::api($agent)->idempotent('a-1')->post(Acted::path($incident), Acted::body($web))->assertUnprocessable()->assertJson(['code' => 'run.required']);
    $created = Agents::api($agent)->inRun($run->id)->idempotent('a-2')->post(Acted::path($incident), Acted::body($web))->assertCreated();

    expect($created->json('agent_run_id'))->toBe($run->id)
        ->and($created->json('recorded_by'))->toBe($agent->username);
});

it('has transitions that never loop to the same status and reach verified only through completed', function (): void {
    foreach (ActionStatus::cases() as $from) {
        expect($from->next())->not->toContain($from);
    }
    $reaching = array_filter(ActionStatus::cases(), static fn (ActionStatus $from): bool => in_array(ActionStatus::Verified, $from->next(), true));

    expect(array_values($reaching))->toBe([ActionStatus::Completed])
        ->and(Action::referenceType()->value)->toBe('ACT');
});

it('flags a verified Action whose every supporting Observation was purged later', function (): void {
    [$incident, $investigator, $web] = actionScene();
    $api = Api::as($investigator);
    $observation = Json::string($api->post(Observed::path($incident), Observed::body(Observed::evidence($incident)))->assertCreated(), 'observation.reference');
    $action = $api->post(Acted::path($incident), Acted::body($web, ['status' => 'verified', 'supporting_observations' => [$observation]]))->assertCreated();

    Purged::purge(Principal::factory()->admin()->create(), $observation);

    expect($api->get(Acted::path($incident, '/'.Json::string($action, 'reference')))->assertOk()->json('verification_unsupported'))->toBeTrue();
});
