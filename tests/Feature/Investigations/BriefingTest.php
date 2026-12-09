<?php

declare(strict_types=1);

use App\Agents\RunClosure;
use App\Entities\IdentifierNamespace;
use App\Incidents\Role;
use Tests\Support\Acted;
use Tests\Support\Agents;
use Tests\Support\Api;
use Tests\Support\Asserted;
use Tests\Support\Estate;
use Tests\Support\Incidents;
use Tests\Support\Investigated;
use Tests\Support\Json;
use Tests\Support\Stated;

it('lets a fresh Agent resume an Investigation from its Briefing alone', function (): void {
    // The first Agent does some work: scope, a question answered, one still open, a linked Assertion with support, a pause.
    $incident = Incidents::create(title: 'Ransomware on the file estate');
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $file = Estate::register('FILE-01', Estate::identifier(IdentifierNamespace::Hostname, 'file-01'), $investigator);
    $first = Agents::create('first-bot');
    Incidents::grant($first, $incident, Role::Agent);
    $firstRun = Agents::openRun($first);
    $firstApi = static fn (string $key) => Agents::api($first)->inRun($firstRun->id)->idempotent($key);

    $created = $firstApi('a1')->post(Investigated::path($incident), Investigated::body($file, ['reason' => 'Lead asked us to find the way in']))->assertCreated();
    $base = Investigated::of($incident, $created);
    $firstApi('a2')->post("{$base}/links", ['kind' => 'agent_run'])->assertCreated();
    $answered = $firstApi('a3')->post("{$base}/questions", ['question' => 'Did the VPN log show the stolen account?'])->assertCreated();
    $firstApi('a4')->patch($base.'/questions/'.Json::string($answered, 'id'), ['status' => 'answered', 'answer' => 'Yes, from 203.0.113.9.', 'version' => 1])->assertOk();
    $firstApi('a5')->post("{$base}/questions", ['question' => 'Which share did they copy first?'])->assertCreated();
    $observation = Asserted::observation($incident, $investigator);
    $assertion = $firstApi('a6')->post(Asserted::path($incident), Asserted::body($file, [
        'statement' => 'The attacker logged in with a stolen VPN account.',
        'links' => [Asserted::supports($observation)],
        'assessment' => ['confidence' => 'medium', 'rationale' => 'One log source.', 'method' => 'model'],
    ]))->assertCreated();
    $firstApi('a7')->post("{$base}/links", ['kind' => 'assertion', 'assertion' => $assertion->json('reference')])->assertCreated();
    $coverage = $firstApi('a7b')->post(Asserted::path($incident), Stated::body($file, 'coverage', 'investigated_no_evidence', ['statement' => 'Searched FILE-01 logs for the stolen account: nothing else.']))->assertCreated();
    $firstApi('a7c')->post("{$base}/links", ['kind' => 'coverage_state_assertion', 'assertion' => $coverage->json('reference')])->assertCreated();
    $firstApi('a8')->patch($base, Investigated::revision($created, ['status' => 'paused', 'reason' => 'Out of budget; resume with the share logs']))->assertOk();
    $firstRun->refresh()->close(RunClosure::Explicit);

    // A second Agent knows only the Investigation reference. One read gives it everything.
    $second = Agents::create('second-bot');
    Incidents::grant($second, $incident, Role::Agent);
    $briefing = Agents::api($second)->get("{$base}/briefing")->assertOk();

    expect($briefing->json('incident'))->toMatchArray(['reference' => $incident->reference, 'title' => 'Ransomware on the file estate'])
        ->and($briefing->json('investigation'))->toMatchArray([
            'reference' => $created->json('reference'),
            'question' => 'How did the attacker reach the file server?',
            'status' => 'paused',
            'window_from' => '2026-10-01T00:00:00+00:00',
            'window_until' => '2026-10-15T00:00:00+00:00',
        ])
        ->and($briefing->json('entities.0'))->toMatchArray(['reference' => $file->reference, 'name' => 'FILE-01'])
        ->and(Json::string($briefing, 'entities.0.identifiers.0.value'))->toBe('file-01')
        ->and(array_column(Json::rows($briefing, 'open_questions'), 'status'))->toBe(['open', 'answered'])
        ->and(Json::rows($briefing, 'open_questions')[1])->toMatchArray(['question' => 'Did the VPN log show the stolen account?', 'answer' => 'Yes, from 203.0.113.9.'])
        ->and($briefing->json('runs.0'))->toMatchArray(['id' => $firstRun->id, 'agent' => 'first-bot', 'model' => 'claude-test', 'purpose' => 'Triage', 'close_reason' => 'explicit'])
        ->and($briefing->json('assertions.0'))->toMatchArray(['reference' => $assertion->json('reference')])
        ->and($briefing->json('assertions.0.revision.statement'))->toBe('The attacker logged in with a stolen VPN account.')
        ->and($briefing->json('assertions.0.assessment.confidence'))->toBe('medium')
        ->and($briefing->json('assertions.0.revision.links.0.target_reference'))->toBe($observation->reference)
        ->and(Json::column($briefing, 'reference', 'assertions'))->toBe([$assertion->json('reference')])
        ->and($briefing->json('coverage.0'))->toMatchArray(['reference' => $coverage->json('reference'), 'disposition' => 'proposed'])
        ->and($briefing->json('coverage.0.revision.details'))->toEqual(['dimension' => 'coverage', 'value' => 'investigated_no_evidence'])
        ->and($briefing->json('coverage.0.revision.subject.reference'))->toBe($file->reference)
        ->and(array_column(Json::rows($briefing, 'history'), 'status'))->toBe(['paused', 'open'])
        ->and(Json::rows($briefing, 'history')[0])->toMatchArray(['reason' => 'Out of budget; resume with the share logs', 'recorded_by' => 'first-bot']);

    // Everything it needs to carry on is in that payload: its own Run, a new question, and the same Revision to build on.
    $secondRun = Agents::openRun($second);
    $secondApi = static fn (string $key) => Agents::api($second)->inRun($secondRun->id)->idempotent($key);
    $secondApi('b1')->post("{$base}/links", ['kind' => 'agent_run'])->assertCreated();
    $secondApi('b2')->post("{$base}/questions", ['question' => 'Did they reach the backup share?'])->assertCreated();
    $secondApi('b3')->patch($base, [
        'question' => $briefing->json('investigation.question'),
        'status' => 'open',
        'entities' => array_column(Json::rows($briefing, 'entities'), 'reference'),
        'window' => ['from' => $briefing->json('investigation.window_from'), 'until' => $briefing->json('investigation.window_until')],
        'based_on' => $briefing->json('investigation.revision_id'),
        'reason' => 'Resuming from the Briefing',
    ])->assertOk()->assertJsonPath('status', 'open');

    $again = Agents::api($second)->get("{$base}/briefing")->assertOk();
    expect(array_column(Json::rows($again, 'runs'), 'agent'))->toBe(['first-bot', 'second-bot'])
        ->and(count(Json::rows($again, 'open_questions')))->toBe(3);
});

it('shows a merged Entity in scope as the Entity it became', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $old = Acted::server('OLD-01', $investigator, 'old-01');
    $new = Acted::server('NEW-01', $investigator, 'new-01');
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($old))->assertCreated();
    Api::as($investigator)->post("/api/v1/entities/{$old->reference}/merge", ['into' => $new->reference, 'based_on' => $old->current_revision_id, 'reason' => 'Same box'])->assertOk();

    $briefing = Api::as($investigator)->get(Investigated::of($incident, $created, '/briefing'))->assertOk();

    expect(array_column(Json::rows($briefing, 'entities'), 'reference'))->toBe([$new->reference]);
});

it('shows the Assertions it links as they are now and withholds nothing the caller may not see', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $file = Acted::server('FILE-01', $investigator);
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $base = Investigated::of($incident, $created);
    $assertion = Api::as($investigator)->post(Asserted::path($incident), Asserted::body($file))->assertCreated();
    Api::as($investigator)->post("{$base}/links", ['kind' => 'assertion', 'assertion' => $assertion->json('reference')])->assertCreated();
    Api::as($investigator)->patch(Asserted::path($incident, '/'.Json::string($assertion, 'reference')), Asserted::body($file, [
        'based_on' => $assertion->json('revision.id'),
        'reason' => 'Clarified',
        'statement' => 'A payload ran on the host, as SYSTEM.',
    ]))->assertOk();

    $briefing = Api::as($investigator)->get("{$base}/briefing")->assertOk();

    expect($briefing->json('assertions.0.revision.statement'))->toBe('A payload ran on the host, as SYSTEM.')
        ->and($briefing->json('assertions.0.revision.number'))->toBe(2);
});

it('lists the Actions taken on the scope Entities, so a fresh Agent knows what the defenders already did', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $file = Acted::server('FILE-01', $investigator);
    $other = Acted::server('WEB-01', $investigator);
    $created = Api::as($investigator)->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $isolate = Api::as($investigator)->post(Acted::path($incident), Acted::body($file, ['summary' => 'Isolate FILE-01']))->assertCreated();
    Api::as($investigator)->post(Acted::path($incident), Acted::body($other, ['summary' => 'Patch WEB-01']))->assertCreated();

    $briefing = Api::as($investigator)->get(Investigated::of($incident, $created, '/briefing'))->assertOk();

    expect(Json::column($briefing, 'reference', 'actions'))->toBe([Json::string($isolate, 'reference')])
        ->and($briefing->json('actions.0.summary'))->toBe('Isolate FILE-01');
});
