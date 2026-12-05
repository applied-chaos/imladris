<?php

declare(strict_types=1);

use App\Findings\Finding;
use App\Models\Principal;
use App\Observations\Observation;
use App\Records\ReviewState;
use App\Review\ClaimReview;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const REVIEW = '/api/incidents/INC-0001/review';

/** @return array{0: ObservationScene, 1: string, 2: string} a scene with Evidence EV-001 and two Observations the Agent recorded */
function reviewScene(): array
{
    $s = ObservationScene::make();
    ObservationScene::evidence();

    return [$s, $s->record('domain_name', ['name' => 'evil.example'], $s->agent), $s->record('ip_address', ['address' => '203.0.113.9'], $s->agent)];
}

function agentFinding(ObservationScene $s, string $statement, bool $cited = true): string
{
    $code = $s->agent->post('/api/incidents/INC-0001/findings', ['statement' => $statement, 'citations' => $cited ? [['target' => 'EV-001']] : []])->assertCreated()->json('code');
    assert(is_string($code));

    return $code;
}

it('lists what Agents proposed, newest first, with counts that ignore the filters', function (): void {
    [$s, $domain] = reviewScene();
    agentFinding($s, 'Spray');
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Human claim', 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->agent->post("/api/incidents/INC-0001/observations/{$domain}/verdicts", ['verdict' => 'malicious', 'citations' => [['evidence' => 'EV-001']]])->assertCreated();

    DB::table('findings')->update(['created_at' => Date::now()->addHour()]);
    DB::table('verdicts')->update(['created_at' => Date::now()->addMinutes(30)]);

    $all = $s->viewer->get(REVIEW)->assertOk();
    expect(Json::column($all, 'code', 'items')[0])->toBe('FD-001')
        ->and(Json::column($all, 'code', 'items')[1])->toBe('VD-001')
        ->and(Json::column($all, 'code', 'items'))->toEqualCanonicalizing(['VD-001', 'FD-001', 'IP-001', 'DN-001'])
        ->and($all->json('counts'))->toBe(['all' => 4, 'finding' => 1, 'relationship' => 0, 'verdict' => 1, 'reference_link' => 0, 'observation' => 2, 'event' => 0, 'clock_skew' => 0, 'course_of_action' => 0, 'indicator' => 0])
        ->and($all->json('agents'))->toBe([['name' => 'agent:triage-bot', 'count' => 4]]);

    $findings = $s->viewer->get(REVIEW.'?kind=finding')->assertOk();
    expect(Json::rows($findings, 'items'))->toHaveCount(1)
        ->and($findings->json('items.0.claim'))->toBe('Spray')
        ->and($findings->json('items.0.support'))->toBe('supported')
        ->and($findings->json('items.0.author'))->toBe('agent:triage-bot')
        ->and($findings->json('counts.all'))->toBe(4);
    expect(Json::rows($s->viewer->get(REVIEW.'?agent=agent:nobody')->assertOk(), 'items'))->toBe([]);
    $s->viewer->get(REVIEW.'?kind=nonsense')->assertUnprocessable();
});

it('accepts a supported claim, keeps its Agent as Author and audits the reviewer with the reason', function (): void {
    [$s] = reviewScene();
    $code = agentFinding($s, 'Spray');
    $before = Finding::query()->where('code', $code)->firstOrFail();

    $done = $s->analyst->post(REVIEW."/{$code}/accept", ['reason' => 'Checked logs'])->assertOk();
    expect($done->json('review_state'))->toBe('accepted')
        ->and($done->json('reviewed_by'))->toBe('analyst')
        ->and($done->json('reason'))->toBe('Checked logs')
        ->and($done->json('author'))->toBe('agent:triage-bot')
        ->and($done->json('author_issuer'))->toBe('lead');

    $after = Finding::query()->where('code', $code)->firstOrFail();
    expect($after->author_id)->toBe($before->author_id)->and($after->version)->toBe($before->version + 1);
    $audit = DB::table('audit_log')->where('entity_type', 'findings')->where('entity_id', $after->id)->orderByDesc('sequence')->first();
    assert($audit !== null);
    expect($audit->action)->toBe('updated')
        ->and($audit->author_id)->toBe(Principal::query()->where('username', 'analyst')->value('id'));
    expect(Json::rows($s->viewer->get(REVIEW)->assertOk(), 'items'))->toHaveCount(2);
});

it('refuses to accept an unsupported claim until it is supported', function (): void {
    [$s] = reviewScene();
    $code = agentFinding($s, 'Hunch', cited: false);

    $s->lead->post(REVIEW."/{$code}/accept")->assertConflict()->assertJsonPath('message', "{$code} not Supported. Add a Citation or leave them out.");
    expect(Finding::query()->where('code', $code)->firstOrFail()->review_state)->toBe(ReviewState::Proposed);

    $s->analyst->post("/api/incidents/INC-0001/findings/{$code}/citations", ['target' => 'EV-001'])->assertCreated();
    $s->lead->post(REVIEW."/{$code}/accept")->assertOk()->assertJsonPath('review_state', 'accepted');
});

it('rejects with a reason, and a Finding that relied on the claim becomes Unsupported', function (): void {
    [$s, $domain, $ip] = reviewScene();
    $s->agent->post('/api/incidents/INC-0001/relationships', ['type' => 'resolves-to', 'source' => $domain, 'target' => $ip, 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'C2 resolves here', 'citations' => [['target' => 'RL-001']]])->assertCreated();
    $s->lead->post(REVIEW."/{$domain}/accept")->assertOk();
    $s->lead->post(REVIEW."/{$ip}/accept")->assertOk();
    $s->lead->post(REVIEW.'/RL-001/accept')->assertOk();
    $s->viewer->get('/api/incidents/INC-0001/findings/FD-001')->assertJsonPath('supported', true);
    expect($s->viewer->get(REVIEW.'/RL-001')->json('relied_on_by'))->toBe([['code' => 'FD-001', 'statement' => 'C2 resolves here']]);

    $s->lead->post(REVIEW.'/RL-001/reject', [])->assertUnprocessable()->assertJsonValidationErrors('reason');
    $s->lead->post(REVIEW.'/RL-001/reject', ['reason' => '  '])->assertUnprocessable();
    $s->lead->post(REVIEW.'/RL-001/reject', ['reason' => 'Passive DNS is stale'])->assertOk()
        ->assertJsonPath('review_state', 'rejected')->assertJsonPath('reviewed_by', 'lead')->assertJsonPath('reason', 'Passive DNS is stale');

    $s->viewer->get('/api/incidents/INC-0001/findings/FD-001')->assertJsonPath('supported', false)
        ->assertJsonPath('support.problems.0.detail', 'rejected link: RL-001 rejected by lead');
});

it('accepts several at once or none', function (): void {
    [$s, $domain] = reviewScene();
    $good = agentFinding($s, 'Spray');
    $weak = agentFinding($s, 'Hunch', cited: false);

    $s->analyst->post(REVIEW.'/accept', ['codes' => [$good, $weak, $domain]])->assertConflict()->assertJsonPath('message', "{$weak} not Supported. Add a Citation or leave them out.");
    $s->analyst->post(REVIEW.'/accept', ['codes' => [$good, 'FD-099']])->assertNotFound();
    expect(Finding::query()->where('review_state', ReviewState::Accepted)->count())->toBe(0);
    $s->analyst->post(REVIEW.'/accept', ['codes' => []])->assertUnprocessable();
    $s->analyst->post(REVIEW.'/accept', ['codes' => ['bad']])->assertUnprocessable();

    $done = $s->analyst->post(REVIEW.'/accept', ['codes' => [$domain, $good, $good]])->assertOk();
    expect(array_map(fn ($c) => [$c['code'], $c['review_state']], Json::rows($done)))->toBe([['DN-001', 'accepted'], ['FD-001', 'accepted']]);
});

it('keeps people only: Agents, Viewers and outsiders cannot review', function (): void {
    [$s] = reviewScene();
    $code = agentFinding($s, 'Spray');

    foreach (['accept', 'reject'] as $verb) {
        $s->agent->post(REVIEW."/{$code}/{$verb}", ['reason' => 'x'])->assertForbidden();
        $s->viewer->post(REVIEW."/{$code}/{$verb}", ['reason' => 'x'])->assertForbidden();
        $s->outsider->post(REVIEW."/{$code}/{$verb}", ['reason' => 'x'])->assertNotFound();
    }
    $s->agent->post(REVIEW.'/accept', ['codes' => [$code]])->assertForbidden();
    $s->viewer->post(REVIEW.'/accept', ['codes' => [$code]])->assertForbidden();
    $s->outsider->get(REVIEW)->assertNotFound();
    expect(Finding::query()->where('code', $code)->firstOrFail()->review_state)->toBe(ReviewState::Proposed);
    expect(ClaimReview::query()->count())->toBe(0);
});

it('converges when a decision is repeated and lets a rejection be reversed', function (): void {
    [$s] = reviewScene();
    $code = agentFinding($s, 'Spray');

    $s->analyst->post(REVIEW."/{$code}/accept")->assertOk();
    $s->analyst->post(REVIEW."/{$code}/accept")->assertOk();
    expect(ClaimReview::query()->count())->toBe(1)->and(Finding::query()->firstOrFail()->version)->toBe(2);

    $s->analyst->post(REVIEW."/{$code}/reject", ['reason' => 'Changed my mind'])->assertOk();
    $s->analyst->post(REVIEW."/{$code}/reject", ['reason' => 'Again'])->assertOk()->assertJsonPath('reason', 'Changed my mind');
    $s->lead->post(REVIEW."/{$code}/accept", ['reason' => 'Second look'])->assertOk()->assertJsonPath('review_state', 'accepted')->assertJsonPath('reviewed_by', 'lead');
    expect(ClaimReview::query()->count())->toBe(3);
});

it('reviews Observations without Evidence, and skips merged ones', function (): void {
    [$s, $domain, $ip] = reviewScene();
    $detail = $s->viewer->get(REVIEW."/{$domain}")->assertOk();
    expect($detail->json('support'))->toBeNull()->and($detail->json('support_detail'))->toBeNull()->and($detail->json('kind'))->toBe('observation');

    $s->analyst->post(REVIEW."/{$domain}/accept")->assertOk();
    expect(Observation::query()->where('code', $domain)->firstOrFail()->review_state)->toBe(ReviewState::Accepted);

    $other = $s->record('host', ['name' => 'fs-02'], $s->agent);
    $host = $s->record('host', ['name' => 'fs-01'], $s->agent);
    $s->analyst->post("/api/incidents/INC-0001/observations/{$other}/merge", [...ObservationScene::mergeVersions($other, $host), 'into' => $host, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated();
    $s->viewer->get(REVIEW."/{$other}")->assertNotFound();
    expect(Json::column($s->viewer->get(REVIEW)->assertOk(), 'code', 'items'))->toEqualCanonicalizing([$host, $ip]);
    $s->viewer->get(REVIEW.'/ZZ-001')->assertNotFound();
});
