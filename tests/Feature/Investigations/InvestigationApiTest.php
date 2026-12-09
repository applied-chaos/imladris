<?php

declare(strict_types=1);

use App\Entities\Entity;
use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\DB;
use Tests\Support\Acted;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Json;

/**
 * An Incident, an Investigator on it and an Entity to investigate.
 *
 * @return array{Incident, Principal, Entity}
 */
function investigationScene(): array
{
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);

    return [$incident, $investigator, Acted::server('FILE-01', $investigator)];
}

it('opens an Investigation with a question, scope and window, open at Revision 1', function (): void {
    [$incident, $investigator, $file] = investigationScene();

    $response = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file, ['reason' => 'Lead asked']))->assertCreated();

    expect($response->json())->toMatchArray([
        'question' => 'How did the attacker reach the file server?',
        'status' => 'open',
        'next_statuses' => ['paused', 'concluded'],
        'window_from' => '2026-10-01T00:00:00+00:00',
        'window_until' => '2026-10-15T00:00:00+00:00',
        'conclusion' => null,
        'revision_number' => 1,
        'recorded_by' => $investigator->username,
        'reason' => 'Lead asked',
        'incident_reference' => $incident->reference,
        'open_question_count' => 0,
        'run_count' => 0,
        'assertion_count' => 0,
    ])
        ->and($response->json('reference'))->toStartWith('INV-')
        ->and($response->json('entities.0'))->toMatchArray(['reference' => $file->reference, 'name' => 'FILE-01']);
});

it('keeps an unbounded window and an empty scope unknown rather than filling them in', function (): void {
    [$incident, $investigator] = investigationScene();

    $response = Api::as($investigator)->post(Investigated::path($incident), ['question' => 'Is anything else affected?'])->assertCreated();

    expect($response->json('window_from'))->toBeNull()->and($response->json('window_until'))->toBeNull()->and($response->json('entities'))->toBe([]);
});

it('refuses an unknown Entity, a reversed window and a blank question', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);

    $api->post(Investigated::path($incident), Investigated::body($file, ['entities' => ['ENT-99999']]))->assertUnprocessable()->assertJsonValidationErrors(['entities.0']);
    $api->post(Investigated::path($incident), Investigated::body($file, ['window' => ['from' => '2026-10-15T00:00:00Z', 'until' => '2026-10-01T00:00:00Z']]))->assertUnprocessable()->assertJsonValidationErrors(['window.until']);
    $api->post(Investigated::path($incident), Investigated::body($file, ['question' => '  ']))->assertUnprocessable()->assertJsonValidationErrors(['question']);
});

it('lists and shows Investigations by reference, filtered by status', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);
    $first = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $second = $api->post(Investigated::path($incident), Investigated::body($file, ['question' => 'Second?']))->assertCreated();
    $api->patch(Investigated::of($incident, $second), Investigated::revision($second, ['status' => 'paused']))->assertOk();

    $all = $api->get(Investigated::path($incident))->assertOk();
    expect(array_column(Json::rows($all, 'data'), 'reference'))->toBe([$first->json('reference'), $second->json('reference')]);
    $paused = $api->get(Investigated::path($incident).'?status=paused')->assertOk();
    expect(array_column(Json::rows($paused, 'data'), 'reference'))->toBe([$second->json('reference')]);
    $api->get(Investigated::of($incident, $first))->assertOk()->assertJsonPath('id', $first->json('id'));
    $api->get(Investigated::path($incident, '/INV-99999'))->assertNotFound();
});

it('hides Investigations from people with no Role on the Incident', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $outsider = Api::as(Incidents::holding(Role::Investigator, Incidents::create()));
    $stakeholder = Api::as(Incidents::holding(Role::ReadOnlyStakeholder, $incident));
    $reference = Json::string($created, 'reference');

    foreach ([$outsider, $stakeholder] as $caller) {
        $caller->get(Investigated::path($incident))->assertForbidden();
        $caller->get(Investigated::path($incident, "/{$reference}"))->assertForbidden();
        $caller->get(Investigated::path($incident, "/{$reference}/briefing"))->assertForbidden();
    }
});

it('lets Reviewers and Blue-team operators read but not change', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $reference = Json::string($created, 'reference');

    foreach ([Role::Reviewer, Role::BlueTeamOperator] as $role) {
        $caller = Api::as(Incidents::holding($role, $incident));
        $caller->get(Investigated::path($incident, "/{$reference}/briefing"))->assertOk();
        $caller->post(Investigated::path($incident), Investigated::body($file))->assertForbidden();
        $caller->post(Investigated::path($incident, "/{$reference}/questions"), ['question' => 'Why?'])->assertForbidden();
    }
});

it('revises along the status table and needs a conclusion to conclude', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $path = Investigated::of($incident, $created);

    $paused = $api->patch($path, Investigated::revision($created, ['status' => 'paused', 'reason' => 'Waiting for logs']))->assertOk();
    expect($paused->json())->toMatchArray(['status' => 'paused', 'revision_number' => 2, 'next_statuses' => ['open', 'concluded'], 'reason' => 'Waiting for logs']);

    $api->patch($path, Investigated::revision($paused, ['status' => 'concluded']))->assertUnprocessable()->assertJsonValidationErrors(['conclusion']);
    $concluded = $api->patch($path, Investigated::revision($paused, ['status' => 'concluded', 'conclusion' => 'Reached via a stolen VPN credential.']))->assertOk();
    expect($concluded->json('conclusion'))->toBe('Reached via a stolen VPN credential.')->and($concluded->json('next_statuses'))->toBe(['open']);

    $api->patch($path, Investigated::revision($concluded, ['status' => 'paused']))->assertUnprocessable()->assertJsonPath('code', 'investigation.invalid_transition');
    $api->patch($path, Investigated::revision($concluded, ['status' => 'open', 'conclusion' => null]))->assertOk()->assertJsonPath('status', 'open');

    $history = $api->get("{$path}/revisions")->assertOk();
    expect(array_column(Json::rows($history, 'data'), 'number'))->toBe([4, 3, 2, 1]);
});

it('answers 409 with the current Investigation when based_on is stale', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $path = Investigated::of($incident, $created);
    $api->patch($path, Investigated::revision($created, ['question' => 'Reworded?']))->assertOk();

    $api->patch($path, Investigated::revision($created, ['question' => 'Another?']))->assertConflict()
        ->assertJsonPath('code', 'version.stale')->assertJsonPath('current.question', 'Reworded?');
});

it('raises, answers and drops Open Questions with version checks', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $questions = Investigated::of($incident, $created, '/questions');

    $raised = $api->post($questions, ['question' => 'Was the backup server touched?'])->assertCreated();
    expect($raised->json())->toMatchArray(['question' => 'Was the backup server touched?', 'status' => 'open', 'answer' => null, 'raised_by' => $investigator->username, 'version' => 1]);

    $path = $questions.'/'.Json::string($raised, 'id');
    $api->patch($path, ['status' => 'answered', 'version' => 1])->assertUnprocessable()->assertJsonValidationErrors(['answer']);
    $answered = $api->patch($path, ['status' => 'answered', 'answer' => 'No, its logs are clean.', 'version' => 1])->assertOk();
    expect($answered->json())->toMatchArray(['status' => 'answered', 'answer' => 'No, its logs are clean.', 'version' => 2]);

    $api->patch($path, ['status' => 'dropped', 'version' => 1])->assertConflict()->assertJsonPath('code', 'version.stale')->assertJsonPath('current.status', 'answered');
    $api->patch($path, ['status' => 'open', 'version' => 2])->assertOk()->assertJsonPath('status', 'open');
    expect($api->get(Investigated::of($incident, $created))->json('open_question_count'))->toBe(1);
});

it('audits each Open Question change, link and Investigation Revision through the audit trail', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $path = Investigated::of($incident, $created);
    $question = $api->post("{$path}/questions", ['question' => 'Why?'])->assertCreated();
    $api->patch($path.'/questions/'.Json::string($question, 'id'), ['status' => 'dropped', 'version' => 1])->assertOk();
    $link = $api->post("{$path}/links", ['kind' => 'assertion', 'assertion' => Json::string(Api::as($investigator)->post(Asserted::path($incident), Asserted::body($file))->assertCreated(), 'reference')])->assertCreated();

    $audit = static fn (string $type, string $id) => DB::table('audit_log')->where('entity_type', $type)->where('entity_id', $id)->orderBy('occurred_at')->orderBy('action')->pluck('action')->all();
    expect($audit('investigations', Json::string($created, 'id')))->toBe(['created'])
        ->and($audit('open_questions', Json::string($question, 'id')))->toBe(['created', 'updated'])
        ->and($audit('investigation_links', Json::string($link, 'id')))->toBe(['created']);
});

it('links an Agent Run and an Assertion once each, and refuses foreign ones', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $api = Api::as($investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $links = Investigated::of($incident, $created, '/links');
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);
    $run = Agents::openRun($agent);
    $assertion = Api::as($investigator)->post(Asserted::path($incident), Asserted::body($file))->assertCreated();

    $first = $api->post($links, ['kind' => 'agent_run', 'agent_run' => $run->id])->assertCreated();
    expect($first->json())->toMatchArray(['kind' => 'agent_run', 'agent_run_id' => $run->id, 'assertion_id' => null, 'linked_by' => $investigator->username]);
    $api->post($links, ['kind' => 'agent_run', 'agent_run' => $run->id])->assertOk()->assertJsonPath('id', $first->json('id'));
    $api->post($links, ['kind' => 'assertion', 'assertion' => $assertion->json('reference')])->assertCreated()->assertJsonPath('assertion_id', $assertion->json('id'));
    $api->post($links, ['kind' => 'assertion', 'assertion' => $assertion->json('id')])->assertOk();

    $other = Incidents::create();
    $foreignAssertion = Api::as(Incidents::holding(Role::Investigator, $other))->post(Asserted::path($other), Asserted::body(Acted::server('X-1', $investigator, 'x1')))->assertCreated();
    $api->post($links, ['kind' => 'assertion', 'assertion' => $foreignAssertion->json('reference')])->assertUnprocessable()->assertJsonValidationErrors(['assertion']);
    $foreignRun = Agents::openRun(Agents::create('other-bot'));
    $api->post($links, ['kind' => 'agent_run', 'agent_run' => $foreignRun->id])->assertUnprocessable()->assertJsonValidationErrors(['agent_run']);
    $api->post($links, ['kind' => 'coverage_state_assertion', 'assertion' => $assertion->json('reference')])->assertUnprocessable()->assertJsonValidationErrors(['kind']);
    $api->post($links, ['kind' => 'agent_run'])->assertUnprocessable()->assertJsonValidationErrors(['agent_run']);

    expect($api->get(Investigated::of($incident, $created))->json())->toMatchArray(['run_count' => 1, 'assertion_count' => 1]);
});

it('lets an Agent link its own open Run by leaving it out, and needs an open Run for any write', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $links = Investigated::of($incident, $created, '/links');
    $agent = Agents::create();
    Incidents::grant($agent, $incident, Role::Agent);

    Agents::api($agent)->idempotent('k1')->post($links, ['kind' => 'agent_run'])->assertUnprocessable()->assertJsonPath('code', 'run.required');

    $run = Agents::openRun($agent);
    Agents::api($agent)->inRun($run->id)->idempotent('k2')->post($links, ['kind' => 'agent_run'])->assertCreated()->assertJsonPath('agent_run_id', $run->id);
    Agents::api($agent)->inRun($run->id)->idempotent('k3')->post(Investigated::of($incident, $created, '/questions'), ['question' => 'Next?'])
        ->assertCreated()->assertJsonPath('raised_in_run', $run->id);
});

it('answers 403 before validating Investigation bodies, and 422s a holder of the capability', function (): void {
    [$incident, $investigator, $file] = investigationScene();
    $reader = Api::as(Incidents::holding(Role::Reviewer, $incident));
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $reference = Json::string($created, 'reference');

    foreach ([['post', ''], ['patch', "/{$reference}"], ['post', "/{$reference}/links"], ['post', "/{$reference}/questions"]] as [$verb, $suffix]) {
        $reader->{$verb}(Investigated::path($incident, $suffix), [])->assertForbidden();
        Api::as($investigator)->{$verb}(Investigated::path($incident, $suffix), [])->assertUnprocessable();
    }
});
