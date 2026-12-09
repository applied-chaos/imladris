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
use Tests\Support\Observed;
use Tests\Support\Reviewed;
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
    Api::as($investigator)->post(Acted::path($incident), Acted::body($file, ['summary' => 'Disable the stolen VPN account']))->assertCreated();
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
        ->and($briefing->json('support.0'))->toMatchArray(['assertion' => $assertion->json('reference'), 'observations' => [$observation->reference], 'withheld_evidence' => 0])
        ->and(Json::column($briefing, 'assertion', 'pending_review'))->toBe([$assertion->json('reference'), $coverage->json('reference')])
        ->and(Json::column($briefing, 'summary', 'actions'))->toBe(['Disable the stolen VPN account'])
        ->and(Json::column($briefing, 'reference', 'timeline.items'))->toContain($observation->reference)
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

it('shows what supports each linked Assertion, withholding Restricted Evidence from a caller who may not read it', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $file = Acted::server('FILE-01', $investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $open = Observed::evidence($incident, by: $investigator, overrides: ['original_path' => '/logs/vpn.log']);
    $vault = Observed::evidence($incident, "vault\n", $investigator, ['sensitivity' => 'restricted', 'original_path' => '/vault/keys.txt']);
    $plain = Json::string($api->post(Observed::path($incident), Observed::body($open))->assertCreated(), 'observation.reference');
    $secret = Json::string($api->post(Observed::path($incident), Observed::body($vault, ['event' => Observed::authentication('root')]))->assertCreated(), 'observation.reference');
    $assertion = Json::string($api->post(Asserted::path($incident), Asserted::body($file, ['links' => [['relation' => 'supports', 'observation' => $plain], ['relation' => 'supports', 'observation' => $secret]]]))->assertCreated(), 'reference');
    $api->post(Investigated::of($incident, $created, '/links'), ['kind' => 'assertion', 'assertion' => $assertion])->assertCreated();
    $base = Investigated::of($incident, $created, '/briefing');

    $seen = $api->get($base)->assertOk();
    $operator = Api::as(Incidents::holding(Role::BlueTeamOperator, $incident))->get($base)->assertOk();

    expect($seen->json('support.0'))->toMatchArray(['assertion' => $assertion, 'observations' => [$plain, $secret], 'evidence' => [$open->reference, $vault->reference], 'withheld_evidence' => 0])
        ->and($operator->json('support.0'))->toMatchArray(['assertion' => $assertion, 'evidence' => [$open->reference], 'withheld_evidence' => 1]);
});

it('lists the linked Assertions still waiting for a Reviewer', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    [$reviewer] = Reviewed::reviewer($incident);
    $file = Acted::server('FILE-01', $investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $links = Investigated::of($incident, $created, '/links');
    $reviewed = Json::string($api->post(Asserted::path($incident), Asserted::body($file, ['statement' => 'Reviewed claim.']))->assertCreated(), 'reference');
    $waiting = Json::string($api->post(Asserted::path($incident), Asserted::body($file, ['statement' => 'Waiting claim.']))->assertCreated(), 'reference');
    foreach ([$reviewed, $waiting] as $reference) {
        $api->post($links, ['kind' => 'assertion', 'assertion' => $reference])->assertCreated();
    }
    Reviewed::review($reviewer, $incident, $reviewed, Json::string($api->get(Asserted::path($incident, "/{$reviewed}")), 'revision.id'))->assertCreated();

    $briefing = $api->get(Investigated::of($incident, $created, '/briefing'))->assertOk();

    expect(Json::rows($briefing, 'pending_review'))->toEqual([['assertion' => $waiting, 'disposition' => 'proposed', 'review_status' => 'unreviewed']]);
});

it('carries the first page of the Incident timeline for the Investigation window, with its cursor', function (): void {
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $file = Acted::server('FILE-01', $investigator);
    $item = Observed::evidence($incident, by: $investigator);
    $inside = Json::string($api->post(Observed::path($incident), Observed::body($item, ['occurred' => ['earliest' => '2026-10-14T02:14:07Z', 'latest' => '2026-10-14T02:14:07Z']]))->assertCreated(), 'observation.reference');
    $earlier = Json::string($api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('early'), 'occurred' => ['earliest' => '2026-10-02T02:00:00Z', 'latest' => '2026-10-02T02:00:00Z']]))->assertCreated(), 'observation.reference');
    $api->post(Observed::path($incident), Observed::body($item, ['event' => Observed::authentication('late'), 'occurred' => ['earliest' => '2026-11-20T02:00:00Z', 'latest' => '2026-11-20T02:00:00Z']]))->assertCreated();
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();

    $briefing = $api->get(Investigated::of($incident, $created, '/briefing'))->assertOk();

    expect(Json::column($briefing, 'reference', 'timeline.items'))->toBe([$earlier, $inside])
        ->and($briefing->json('timeline.next_cursor'))->toBeNull();
});

it('is as of the time asked: the Investigation, links, Questions and Assertions as they stood then', function (): void {
    Reviewed::at('09:00:00');
    $incident = Incidents::create();
    $investigator = Incidents::holding(Role::Investigator, $incident);
    $api = Api::as($investigator);
    $file = Acted::server('FILE-01', $investigator);
    $created = $api->post(Investigated::path($incident), Investigated::body($file))->assertCreated();
    $base = Investigated::of($incident, $created);
    $assertion = Json::string($api->post(Asserted::path($incident), Asserted::body($file))->assertCreated(), 'reference');

    Reviewed::at('10:00:00');
    $api->post("{$base}/links", ['kind' => 'assertion', 'assertion' => $assertion])->assertCreated();
    $question = Json::string($api->post("{$base}/questions", ['question' => 'Who?'])->assertCreated(), 'id');
    $api->patch($base, Investigated::revision($created, ['status' => 'paused', 'reason' => 'Waiting']))->assertOk();

    Reviewed::at('11:00:00');
    $api->delete("{$base}/links?kind=assertion&assertion={$assertion}")->assertNoContent();
    $api->patch("{$base}/questions/{$question}", ['status' => 'answered', 'answer' => 'Bob', 'version' => 1])->assertOk();
    Reviewed::at('12:00:00');

    $early = $api->get("{$base}/briefing?as_of=2026-12-10T09:30:00Z")->assertOk();
    $middle = $api->get("{$base}/briefing?as_of=2026-12-10T10:30:00Z")->assertOk();
    $now = $api->get("{$base}/briefing")->assertOk();

    expect($early->json('investigation.status'))->toBe('open')->and(Json::rows($early, 'open_questions'))->toBe([])->and(Json::rows($early, 'assertions'))->toBe([])
        ->and($middle->json('investigation.status'))->toBe('paused')->and(Json::column($middle, 'status', 'open_questions'))->toBe(['open'])
        ->and(Json::column($middle, 'reference', 'assertions'))->toBe([$assertion])->and($middle->json('as_of'))->toBe('2026-12-10T10:30:00+00:00')
        ->and(Json::column($now, 'status', 'open_questions'))->toBe(['answered'])->and(Json::rows($now, 'assertions'))->toBe([]);
    $api->get("{$base}?as_of=2026-12-10T09:30:00Z")->assertOk()->assertJsonPath('status', 'open');
    $api->get("{$base}?as_of=2026-12-10T08:00:00Z")->assertNotFound();
});
