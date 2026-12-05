<?php

declare(strict_types=1);

use App\Evidence\EvidenceStatus;
use App\Records\ReviewState;
use Illuminate\Support\Facades\Date;
use Tests\Support\ActionScene;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const ACTIONS = ActionScene::BASE;
const ACTION_REVIEW = '/api/incidents/INC-0001/review';

it('records an action with targets, owner and due date, with gap-free codes', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    $created = $s->analyst->post(ACTIONS, [
        'name' => 'Isolate fs-01', 'description' => 'Pull it off the VLAN', 'owner' => 'analyst', 'due' => '2026-12-20', 'confidence' => 70,
        'targets' => [['relation' => 'remediates', 'code' => $host], ['relation' => 'mitigates', 'code' => 'T1566']],
    ])->assertCreated();
    $created->assertJsonPath('action.code', 'CA-001')->assertJsonPath('action.status', 'planned')->assertJsonPath('action.owner', 'analyst')
        ->assertJsonPath('action.due', '2026-12-20')->assertJsonPath('action.done_at', null)->assertJsonPath('action.review_state', 'accepted')
        ->assertJsonPath('action.targets.0.code', $host)->assertJsonPath('action.targets.0.relation', 'remediates')->assertJsonPath('action.targets.0.reference', false)
        ->assertJsonPath('action.targets.1.code', 'T1566')->assertJsonPath('action.targets.1.reference', true)
        ->assertJsonPath('action.tlp_inherited', true)->assertJsonPath('action.support', null);
    expect(ActionScene::action($s, ['name' => 'Reset passwords']))->toBe('CA-002');

    $s->viewer->get(ACTIONS.'/CA-001')->assertOk()->assertJsonPath('action.name', 'Isolate fs-01')->assertJsonPath('citations', []);
});

it('lists with filters and counts per status', function (): void {
    $s = ObservationScene::make();
    ActionScene::action($s, ['owner' => 'analyst']);
    ActionScene::action($s, ['name' => 'Block domain', 'status' => 'in_progress']);
    ActionScene::action($s, ['name' => 'Wipe', 'status' => 'abandoned']);

    $all = $s->viewer->get(ACTIONS)->assertOk();
    expect(Json::column($all, 'code', 'items'))->toBe(['CA-001', 'CA-002', 'CA-003'])->and($all->json('counts'))->toBe(['all' => 3, 'planned' => 1, 'in_progress' => 1, 'done' => 0, 'abandoned' => 1]);
    expect(Json::column($s->viewer->get(ACTIONS.'?status=in_progress'), 'code', 'items'))->toBe(['CA-002']);
    $owned = $s->viewer->get(ACTIONS.'?owner=analyst');
    expect(Json::column($owned, 'code', 'items'))->toBe(['CA-001'])->and($owned->json('counts.all'))->toBe(3);
    $s->viewer->get(ACTIONS.'?status=nope')->assertUnprocessable();
});

it('enforces roles, Incident membership and Agent proposals', function (): void {
    $s = ObservationScene::make();
    $s->viewer->post(ACTIONS, ['name' => 'x'])->assertForbidden();
    $s->outsider->get(ACTIONS)->assertNotFound();
    $s->outsider->post(ACTIONS, ['name' => 'x'])->assertNotFound();

    $code = ActionScene::action($s, [], $s->agent);
    $s->viewer->get(ACTIONS."/{$code}")->assertJsonPath('action.review_state', 'proposed')->assertJsonPath('action.author', 'agent:triage-bot');
    $s->viewer->patch(ACTIONS."/{$code}", ['version' => 1, 'name' => 'y'])->assertForbidden();
    $s->viewer->delete(ACTIONS."/{$code}?version=1")->assertForbidden();
});

it('rejects bad input, owners who are not people in the Incident and impossible targets', function (): void {
    $s = ObservationScene::make();
    $host = $s->record('host', ['name' => 'fs-01']);
    $ip = $s->record('ip_address', ['address' => '203.0.113.9']);

    $s->analyst->post(ACTIONS, [])->assertUnprocessable()->assertJsonValidationErrors('name');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'owner' => 'outsider'])->assertUnprocessable()->assertJsonValidationErrors('owner');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'owner' => 'agent:triage-bot'])->assertUnprocessable()->assertJsonValidationErrors('owner');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'targets' => [['relation' => 'mitigates', 'code' => $host]]])->assertUnprocessable()->assertJsonValidationErrors('targets.0.code');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'targets' => [['relation' => 'remediates', 'code' => $ip]]])->assertUnprocessable()->assertJsonValidationErrors('targets.0.code');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'targets' => [['relation' => 'remediates', 'code' => 'HO-099']]])->assertUnprocessable()->assertJsonValidationErrors('targets.0.code');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'targets' => [['relation' => 'remediates', 'code' => 'T9999']]])->assertUnprocessable()->assertJsonValidationErrors('targets.0.code');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'status' => 'planned', 'done_at' => '2026-11-28T02:25:48Z'])->assertUnprocessable()->assertJsonValidationErrors('done_at');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'status' => 'done', 'done_at' => '2999-01-01T00:00:00Z'])->assertUnprocessable()->assertJsonValidationErrors('done_at');
    $s->analyst->post(ACTIONS, ['name' => 'x', 'citations' => [['evidence' => 'EV-404']]])->assertUnprocessable()->assertJsonValidationErrors('citations.0.evidence');
    expect($s->viewer->get(ACTIONS)->json('counts.all'))->toBe(0);
});

it('sets done_at on done (a past time may be given) and clears it on leaving done', function (): void {
    $s = ObservationScene::make();
    Date::setTestNow('2026-12-01T10:00:00Z');
    $code = ActionScene::action($s);

    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 1, 'status' => 'done'])->assertOk()->assertJsonPath('action.done_at', '2026-12-01T10:00:00Z')->assertJsonPath('action.version', 2);
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 2, 'status' => 'done', 'done_at' => '2026-11-30T08:00:00Z'])->assertOk()->assertJsonPath('action.done_at', '2026-11-30T08:00:00Z');
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 3, 'name' => 'Isolate it'])->assertOk()->assertJsonPath('action.done_at', '2026-11-30T08:00:00Z');
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 4, 'status' => 'in_progress', 'done_at' => '2026-11-30T08:00:00Z'])->assertUnprocessable();
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 4, 'status' => 'in_progress'])->assertOk()->assertJsonPath('action.done_at', null);
    $past = $s->analyst->post(ACTIONS, ['name' => 'After the fact', 'status' => 'done', 'done_at' => '2026-11-29T00:00:00Z'])->assertCreated();
    $past->assertJsonPath('action.done_at', '2026-11-29T00:00:00Z');
    Date::setTestNow();
});

it('edits fields and replaces targets, answers 409 with the current action on a stale version and tombstones on delete', function (): void {
    $s = ObservationScene::make();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-02']);
    $code = ActionScene::action($s, ['targets' => [['relation' => 'remediates', 'code' => $a]]]);

    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 1, 'targets' => [['relation' => 'remediates', 'code' => $b]], 'owner' => 'lead', 'confidence' => 40, 'due' => '2026-12-31'])->assertOk()
        ->assertJsonPath('action.targets.0.code', $b)->assertJsonCount(1, 'action.targets')->assertJsonPath('action.owner', 'lead')->assertJsonPath('action.confidence', 40)->assertJsonPath('action.version', 2);
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 2, 'owner' => null, 'confidence' => null, 'due' => null])->assertOk()->assertJsonPath('action.owner', null)->assertJsonPath('action.due', null)->assertJsonPath('action.confidence', null);
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 1, 'name' => 'late'])->assertConflict()->assertJsonPath('current.name', 'Isolate the file server')->assertJsonPath('current.version', 3);
    $s->analyst->patch(ACTIONS."/{$code}", ['name' => 'no version'])->assertUnprocessable();

    $s->analyst->delete(ACTIONS."/{$code}?version=1")->assertConflict()->assertJsonPath('current.code', $code);
    $s->analyst->delete(ACTIONS."/{$code}?version=3")->assertNoContent();
    $s->viewer->get(ACTIONS."/{$code}")->assertNotFound();
    expect($s->viewer->get(ACTIONS)->json('counts.all'))->toBe(0);
    expect(ActionScene::action($s, ['name' => 'Again']))->toBe('CA-002');
});

it('cites and uncites Evidence and refuses pending Evidence', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    ObservationScene::evidence('EV-002', EvidenceStatus::Pending);
    $code = ActionScene::action($s);

    $citation = $s->analyst->post(ACTIONS."/{$code}/citations", ['evidence' => 'EV-001', 'locator' => 'ticket 4412'])->assertCreated()->json('id');
    assert(is_string($citation));
    $s->analyst->post(ACTIONS."/{$code}/citations", ['evidence' => 'EV-002'])->assertUnprocessable()->assertJsonValidationErrors('evidence');
    $s->viewer->get(ACTIONS."/{$code}")->assertJsonPath('citations.0.evidence', 'EV-001')->assertJsonPath('action.citation_count', 1);
    $s->viewer->delete(ACTIONS."/{$code}/citations/{$citation}?version=1")->assertForbidden();
    $s->analyst->delete(ACTIONS."/{$code}/citations/{$citation}?version=1")->assertNoContent();
    $s->viewer->get(ACTIONS."/{$code}")->assertJsonPath('citations', []);
});

it('reports done actions Unsupported until they cite Evidence', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $bare = ActionScene::action($s, ['status' => 'done']);
    $cited = ActionScene::action($s, ['status' => 'done', 'citations' => [['evidence' => 'EV-001']]]);
    $planned = ActionScene::action($s);

    expect($s->viewer->get(ACTIONS)->json('items.*.support'))->toBe(['unsupported', 'supported', null]);
    $s->viewer->get(ACTIONS."/{$bare}")->assertJsonPath('action.support', 'unsupported');
    $s->viewer->get(ACTIONS."/{$cited}")->assertJsonPath('action.support', 'supported')->assertJsonPath('action.done_at', fn (mixed $v): bool => is_string($v));
    expect($planned)->toBe('CA-003');
});

it('lets a Finding cite an action and shows it in cited_by, refusing delete while cited', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $action = ActionScene::action($s, ['status' => 'done', 'citations' => [['evidence' => 'EV-001']]]);
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Containment completed', 'citations' => [['target' => $action]]])->assertCreated()->assertJsonPath('supported', true);

    $s->viewer->get(ACTIONS."/{$action}")->assertJsonPath('cited_by', ['FD-001']);
    $s->analyst->delete(ACTIONS."/{$action}?version=1")->assertConflict()->assertJsonPath('codes', ['FD-001']);
    $s->viewer->get('/api/incidents/INC-0001/findings/FD-001')->assertOk()->assertJsonPath('support.state', 'supported');
});

it('breaks a Finding\'s Support when the action it cites is not done and uncited', function (): void {
    $s = ObservationScene::make();
    $action = ActionScene::action($s);
    $s->analyst->post('/api/incidents/INC-0001/findings', ['statement' => 'Containment planned', 'citations' => [['target' => $action]]])->assertCreated()->assertJsonPath('supported', false);
});

it('needs Support to accept an action only when it is done', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $planned = ActionScene::action($s, ['status' => 'in_progress'], $s->agent);
    $doneBare = ActionScene::action($s, ['name' => 'Reset passwords'], $s->agent);
    $doneCited = ActionScene::action($s, ['name' => 'Block domain', 'citations' => [['evidence' => 'EV-001']]], $s->agent);
    foreach ([$doneBare, $doneCited] as $code) {
        $s->agent->patch(ACTIONS."/{$code}", ['version' => 1, 'status' => 'done'])->assertOk();
    }

    $queue = $s->viewer->get(ACTION_REVIEW.'?kind=course_of_action')->assertOk();
    expect($queue->json('counts.course_of_action'))->toBe(3)
        ->and(array_column(Json::rows($queue, 'items'), 'support', 'code'))->toEqual([$planned => null, $doneBare => 'unsupported', $doneCited => 'supported']);

    $s->analyst->post(ACTION_REVIEW."/{$planned}/accept", ['reason' => 'Agreed plan'])->assertOk()->assertJsonPath('review_state', 'accepted');
    $s->analyst->post(ACTION_REVIEW."/{$doneBare}/accept", ['reason' => 'ok'])->assertConflict()->assertJsonPath('codes', [$doneBare]);
    $s->analyst->post(ACTION_REVIEW."/{$doneCited}/accept", ['reason' => 'Ticket checked'])->assertOk()->assertJsonPath('review_state', 'accepted');
    $s->analyst->post(ACTION_REVIEW."/{$doneBare}/reject", ['reason' => 'No proof'])->assertOk();
});

it('sets an action back to proposed when an Agent moves it to done, but not a person', function (): void {
    $s = ObservationScene::make();
    $theirs = ActionScene::action($s);
    $s->analyst->post(ACTION_REVIEW."/{$theirs}/accept", ['reason' => 'ok'])->assertOk();
    $s->agent->patch(ACTIONS."/{$theirs}", ['version' => 1, 'status' => 'done'])->assertOk()->assertJsonPath('action.review_state', 'proposed');

    $mine = ActionScene::action($s, ['name' => 'Other']);
    $s->analyst->patch(ACTIONS."/{$mine}", ['version' => 1, 'status' => 'done'])->assertOk()->assertJsonPath('action.review_state', 'accepted');
    $proposed = ActionScene::action($s, ['name' => 'Agent done at once', 'status' => 'done'], $s->agent);
    expect(Json::string($s->viewer->get(ACTIONS."/{$proposed}"), 'action.review_state'))->toBe(ReviewState::Proposed->value);
});

it('shows actions in the Markings page type, route and effective markings', function (): void {
    $s = ObservationScene::make();
    $code = ActionScene::action($s);
    $put = $s->lead->put("/api/incidents/INC-0001/records/{$code}/markings", ['version' => 1, 'tlp' => 'RED'])->assertOk();
    $put->assertJsonPath('tlp', 'RED');
    $s->viewer->get(ACTIONS."/{$code}")->assertJsonPath('action.tlp', 'RED')->assertJsonPath('action.tlp_inherited', false)->assertJsonPath('action.pap_inherited', true);
});

it('moves targets to the survivor of an Observation Merge, drops duplicates and restores them on reverse', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $a = $s->record('host', ['name' => 'fs-01']);
    $b = $s->record('host', ['name' => 'fs-01.corp']);
    $moved = ActionScene::action($s, ['targets' => [['relation' => 'remediates', 'code' => $b]]]);
    $both = ActionScene::action($s, ['name' => 'Both', 'targets' => [['relation' => 'remediates', 'code' => $a], ['relation' => 'remediates', 'code' => $b]]]);
    $base = ActionScene::BASE;

    $merge = Json::string($s->analyst->post("/api/incidents/INC-0001/observations/{$b}/merge", [...ObservationScene::mergeVersions($b, $a), 'into' => $a, 'resolutions' => ['name' => 'survivor'], 'citations' => [['evidence' => 'EV-001']]])->assertCreated(), 'id');
    $s->viewer->get("{$base}/{$moved}")->assertJsonPath('action.targets.0.code', $a);
    $s->viewer->get("{$base}/{$both}")->assertJsonCount(1, 'action.targets')->assertJsonPath('action.targets.0.code', $a);

    $s->analyst->post("/api/incidents/INC-0001/merges/{$merge}/reverse")->assertOk();
    $s->viewer->get("{$base}/{$moved}")->assertJsonPath('action.targets.0.code', $b);
    expect(Json::column($s->viewer->get("{$base}/{$both}"), 'code', 'action.targets'))->toEqualCanonicalizing([$a, $b]);
});

it('is read-only on a closed Incident', function (): void {
    $s = ObservationScene::make();
    $code = ActionScene::action($s);
    $s->lead->post('/api/incidents/INC-0001/status', ['status' => 'closed', 'version' => 1])->assertOk();

    $s->analyst->post(ACTIONS, ['name' => 'x'])->assertStatus(423);
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 1, 'name' => 'y'])->assertStatus(423);
    $s->viewer->get(ACTIONS."/{$code}")->assertOk();
});

it('audits every change with its Author', function (): void {
    $s = ObservationScene::make();
    $code = ActionScene::action($s);
    $s->analyst->patch(ACTIONS."/{$code}", ['version' => 1, 'status' => 'in_progress'])->assertOk();
    $rows = Json::rows($s->lead->get('/api/incidents/INC-0001/audit'));
    expect(array_values(array_filter($rows, static fn (array $r): bool => ($r['entity_type'] ?? null) === 'course_of_actions')))->toHaveCount(2);
});
