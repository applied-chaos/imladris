<?php

declare(strict_types=1);

use App\Citations\Citations;
use App\Citations\ClaimType;
use App\Citations\NewCitation;
use App\Evidence\EvidenceStatus;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Relationship;
use App\Records\ReviewState;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

const FINDINGS = '/api/incidents/INC-0001/findings';

/** Draws RL-001 between two new hosts and returns its code. */
function relationshipCiting(ObservationScene $s): string
{
    $s->record('host', ['name' => 'a']);
    $s->record('host', ['name' => 'b']);

    return ObservationScene::relate('HO-001', 'HO-002')->code;
}

function cite(string $relationship, string $evidence): void
{
    $incident = Incident::query()->where('code', 'INC-0001')->firstOrFail();
    $claim = Relationship::query()->where('code', $relationship)->firstOrFail();
    app(Citations::class)->add($incident, ClaimType::Relationship, $claim->id, new NewCitation($evidence), Principal::query()->where('username', 'analyst')->firstOrFail());
}

it('states a Finding with Author, Review State and Confidence, supported by Evidence it cites', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();

    $r = $s->analyst->post(FINDINGS, [
        'statement' => 'Initial access via VPN', 'narrative' => 'Seen in the logs', 'confidence' => 85,
        'citations' => [['target' => 'EV-001', 'locator' => 'lines 1-2', 'excerpt' => 'login ok']],
    ])->assertCreated()
        ->assertJsonPath('code', 'FD-001')->assertJsonPath('created_by', 'analyst')->assertJsonPath('author_kind', 'human')
        ->assertJsonPath('review_state', 'accepted')->assertJsonPath('confidence', 85)->assertJsonPath('confidence_label', 'high')
        ->assertJsonPath('state', 'supported')->assertJsonPath('supported', true)->assertJsonPath('version', 1)
        ->assertJsonPath('citations.0.target', 'EV-001')->assertJsonPath('citations.0.kind', 'evidence')
        ->assertJsonPath('citations.0.stance', 'supports')->assertJsonPath('citations.0.locator', 'lines 1-2')
        ->assertJsonPath('citations.0.excerpt', 'login ok')->assertJsonPath('support.tree.children.0.end', 'evidence');

    $s->viewer->get(FINDINGS.'/FD-001')->assertOk()->assertJsonPath('narrative', 'Seen in the logs');
    expect($r->json('updated_at'))->toBeString();
});

it('starts a Finding from an Agent proposed', function (): void {
    $s = ObservationScene::make();

    $s->agent->post(FINDINGS, ['statement' => 'Beaconing'])->assertCreated()->assertJsonPath('review_state', 'proposed')->assertJsonPath('created_by', 'agent:triage-bot');
});

it('flags a Finding that cites nothing as unsupported', function (): void {
    $s = ObservationScene::make();

    $s->analyst->post(FINDINGS, ['statement' => 'Bare claim'])->assertCreated()
        ->assertJsonPath('state', 'unsupported')->assertJsonPath('problems', ['no_evidence'])->assertJsonPath('why', 'no Evidence: FD-001 cites nothing')
        ->assertJsonPath('support.problems.0.path', ['FD-001']);
});

it('refuses citing pending or failed Evidence, Evidence of another Incident and unknown records, and rolls the Finding back', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence('EV-001', EvidenceStatus::Pending);
    ObservationScene::evidence('EV-002', EvidenceStatus::Failed);

    foreach (['EV-001', 'EV-002', 'EV-009', 'RL-009', 'FD-009'] as $target) {
        $s->analyst->post(FINDINGS, ['statement' => 'x', 'citations' => [['target' => $target]]])->assertUnprocessable()->assertJsonValidationErrors('citations.0.target');
    }
    expect(DB::table('findings')->count())->toBe(0);
    $s->analyst->post(FINDINGS, ['statement' => 'x'])->assertCreated()->assertJsonPath('code', 'FD-001');
    $s->analyst->post(FINDINGS.'/FD-001/citations', ['target' => 'EV-001'])->assertUnprocessable()->assertJsonValidationErrors('target');
    $s->analyst->post(FINDINGS.'/FD-001/citations', ['target' => 'nope'])->assertUnprocessable();
});

it('validates the statement, narrative and Confidence', function (): void {
    $s = ObservationScene::make();

    foreach ([['statement' => ''], ['statement' => str_repeat('x', 301)], ['statement' => 'x', 'confidence' => 101], ['statement' => 'x', 'confidence' => -1], ['statement' => 'x', 'narrative' => str_repeat('x', 20001)]] as $body) {
        $s->analyst->post(FINDINGS, $body)->assertUnprocessable();
    }
    $s->analyst->post(FINDINGS, ['statement' => 'x', 'confidence' => 0])->assertCreated()->assertJsonPath('confidence', 0)->assertJsonPath('confidence_label', 'none');
});

it('follows a chain through a Relationship and another Finding to Evidence', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $rl = relationshipCiting($s);
    cite($rl, 'EV-001');
    $s->analyst->post(FINDINGS, ['statement' => 'Password spray', 'citations' => [['target' => 'EV-001']]])->assertCreated();

    $top = $s->analyst->post(FINDINGS, ['statement' => 'Access via svc_backup', 'citations' => [['target' => $rl], ['target' => 'FD-001']]])
        ->assertCreated()->assertJsonPath('supported', true);

    expect(Json::column($top, 'kind', 'citations'))->toBe(['relationship', 'finding'])
        ->and($top->json('citations.0.note'))->toBe('cites EV-001')->and($top->json('citations.1.note'))->toBe('Finding · supported');
    $s->viewer->get(FINDINGS.'/FD-001')->assertJsonPath('cited_by', [['code' => 'FD-002', 'statement' => 'Access via svc_backup', 'stance' => 'supports']]);
});

it('leaves a Finding unsupported when a cited Relationship cites no Evidence, and when one chain of two is broken', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $rl = relationshipCiting($s);

    $s->analyst->post(FINDINGS, ['statement' => 'Only the edge', 'citations' => [['target' => $rl]]])->assertCreated()
        ->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'no_evidence')->assertJsonPath('support.problems.0.path', ['FD-001', $rl]);
    $s->analyst->post(FINDINGS, ['statement' => 'Both', 'citations' => [['target' => 'EV-001'], ['target' => $rl]]])->assertCreated()
        ->assertJsonPath('supported', false)->assertJsonPath('support.counted_links', 2);
});

it('breaks support on a rejected Relationship and does not count a proposed one', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $rl = relationshipCiting($s);
    cite($rl, 'EV-001');
    $s->analyst->post(FINDINGS, ['statement' => 'x', 'citations' => [['target' => 'EV-001'], ['target' => $rl]]])->assertCreated();

    Relationship::query()->where('code', $rl)->update(['review_state' => ReviewState::Proposed]);
    $s->viewer->get(FINDINGS.'/FD-001')->assertJsonPath('supported', true)->assertJsonPath('support.counted_links', 1)->assertJsonPath('support.tree.children.1.counted', false);

    Relationship::query()->where('code', $rl)->update(['review_state' => ReviewState::Rejected]);
    $s->viewer->get(FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('support.problems.0.kind', 'rejected')->assertJsonPath('citations.1.review_state', 'rejected');
});

it('flags a cycle and lists it', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(FINDINGS, ['statement' => 'A'])->assertCreated();
    $s->analyst->post(FINDINGS, ['statement' => 'B', 'citations' => [['target' => 'FD-001']]])->assertCreated();
    $s->analyst->post(FINDINGS.'/FD-001/citations', ['target' => 'FD-002'])->assertCreated();

    $s->viewer->get(FINDINGS.'/FD-001')->assertJsonPath('supported', false)->assertJsonPath('problems', ['cycle'])
        ->assertJsonPath('support.problems.0.path', ['FD-001', 'FD-002', 'FD-001']);
    $s->viewer->get(FINDINGS.'?support=cycle')->assertJsonCount(2, 'items')->assertJsonPath('counts.cycle', 2);
});

it('refuses a Finding citing itself or the same record twice', function (): void {
    $s = ObservationScene::make();
    $rl = relationshipCiting($s);
    $s->analyst->post(FINDINGS, ['statement' => 'x', 'citations' => [['target' => $rl]]])->assertCreated();

    $s->analyst->post(FINDINGS.'/FD-001/citations', ['target' => 'FD-001'])->assertUnprocessable();
    $s->analyst->post(FINDINGS.'/FD-001/citations', ['target' => $rl])->assertConflict();
});

it('shows a refuting Citation without breaking support unless it outweighs the supporting ones', function (): void {
    $s = ObservationScene::make();
    foreach (['EV-001', 'EV-002', 'EV-003', 'EV-004'] as $code) {
        ObservationScene::evidence($code);
    }
    $s->analyst->post(FINDINGS, ['statement' => 'x', 'citations' => [['target' => 'EV-001'], ['target' => 'EV-002'], ['target' => 'EV-003'], ['target' => 'EV-004', 'stance' => 'refutes']]])->assertCreated()
        ->assertJsonPath('state', 'supported')->assertJsonPath('supported', true)->assertJsonPath('support.refuted_by.0.code', 'EV-004');

    $s->analyst->post(FINDINGS, ['statement' => 'y', 'citations' => [['target' => 'EV-001'], ['target' => 'EV-004', 'stance' => 'refutes']]])->assertCreated()
        ->assertJsonPath('state', 'refuted')->assertJsonPath('supported', true);
    expect($s->viewer->get(FINDINGS)->json('counts'))->toBe(['all' => 2, 'supported' => 1, 'unsupported' => 0, 'refuted' => 1, 'cycle' => 0]);
});

it('filters the list by support and counts every Finding', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post(FINDINGS, ['statement' => 'Backed', 'citations' => [['target' => 'EV-001']]]);
    $s->analyst->post(FINDINGS, ['statement' => 'Bare']);

    $unsupported = $s->viewer->get(FINDINGS.'?support=unsupported')->assertOk();
    expect(Json::column($unsupported, 'statement', 'items'))->toBe(['Bare'])->and($unsupported->json('counts'))->toBe(['all' => 2, 'supported' => 1, 'unsupported' => 1, 'refuted' => 0, 'cycle' => 0]);
    $s->viewer->get(FINDINGS.'?support=bogus')->assertUnprocessable();
    expect(Json::column($s->viewer->get(FINDINGS), 'code', 'items'))->toHaveCount(2);
});

it('lets Viewers read, Analysts and Agents write, and hides the Incident from outsiders', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(FINDINGS, ['statement' => 'x'])->assertCreated();

    $s->viewer->get(FINDINGS.'/FD-001')->assertOk();
    $s->viewer->post(FINDINGS, ['statement' => 'y'])->assertForbidden();
    $s->viewer->post(FINDINGS.'/FD-001/citations', ['target' => 'FD-001'])->assertForbidden();
    $s->viewer->patch(FINDINGS.'/FD-001', ['version' => 1, 'statement' => 'z'])->assertForbidden();
    $s->viewer->delete(FINDINGS.'/FD-001?version=1')->assertForbidden();
    $s->outsider->get(FINDINGS)->assertNotFound();
    $s->outsider->get(FINDINGS.'/FD-001')->assertNotFound();
    $s->lead->get(FINDINGS)->assertOk();
});

it('edits a Finding by version, clearing Confidence with null, and answers a stale version with the current one', function (): void {
    $s = ObservationScene::make();
    $s->analyst->post(FINDINGS, ['statement' => 'x', 'confidence' => 50, 'narrative' => 'n'])->assertCreated();

    $s->analyst->patch(FINDINGS.'/FD-001', ['statement' => 'Better'])->assertUnprocessable();
    $s->analyst->patch(FINDINGS.'/FD-001', ['version' => 1, 'statement' => 'Better', 'confidence' => null, 'narrative' => null])->assertOk()
        ->assertJsonPath('statement', 'Better')->assertJsonPath('confidence', null)->assertJsonPath('narrative', '')->assertJsonPath('version', 2);
    $s->analyst->patch(FINDINGS.'/FD-001', ['version' => 2, 'statement' => null])->assertUnprocessable();
    $s->analyst->patch(FINDINGS.'/FD-001', ['version' => 2, 'confidence' => 101])->assertUnprocessable();
    $s->analyst->patch(FINDINGS.'/FD-001', ['version' => 1, 'statement' => 'Stale'])->assertConflict()
        ->assertJsonPath('current.statement', 'Better')->assertJsonPath('current.version', 2);
    $s->analyst->patch(FINDINGS.'/FD-001', ['version' => 2, 'narrative' => 'kept statement'])->assertOk()->assertJsonPath('statement', 'Better');
});

it('withdraws a Citation of Evidence or of a record by version', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $rl = relationshipCiting($s);
    $detail = $s->analyst->post(FINDINGS, ['statement' => 'x', 'citations' => [['target' => 'EV-001'], ['target' => $rl]]])->assertCreated();
    [$evidence, $edge] = Json::column($detail, 'id', 'citations');

    $s->analyst->delete(FINDINGS."/FD-001/citations/{$evidence}")->assertUnprocessable();
    $s->analyst->delete(FINDINGS."/FD-001/citations/{$evidence}?version=9")->assertConflict()->assertJsonPath('current.id', $evidence)->assertJsonPath('current.target', 'EV-001');
    $s->analyst->delete(FINDINGS."/FD-001/citations/{$evidence}?version=1")->assertNoContent();
    $s->analyst->delete(FINDINGS."/FD-001/citations/{$edge}?version=1")->assertNoContent();
    $s->analyst->delete(FINDINGS."/FD-001/citations/{$edge}?version=1")->assertNotFound();
    $s->viewer->get(FINDINGS.'/FD-001')->assertJsonCount(0, 'citations')->assertJsonPath('state', 'unsupported');
});

it('removes a Finding with its Citations unless another Finding cites it', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post(FINDINGS, ['statement' => 'base', 'citations' => [['target' => 'EV-001']]])->assertCreated();
    $s->analyst->post(FINDINGS, ['statement' => 'top', 'citations' => [['target' => 'FD-001']]])->assertCreated();

    $s->analyst->delete(FINDINGS.'/FD-001')->assertUnprocessable();
    $s->analyst->delete(FINDINGS.'/FD-001?version=7')->assertConflict()->assertJsonPath('current.code', 'FD-001');
    $s->analyst->delete(FINDINGS.'/FD-001?version=1')->assertConflict()->assertJsonPath('message', 'Cited by FD-002; remove those Citations first.');
    $s->viewer->get(FINDINGS.'/FD-001')->assertOk()->assertJsonCount(1, 'citations');

    $s->analyst->delete(FINDINGS.'/FD-002?version=1')->assertNoContent();
    $s->analyst->delete(FINDINGS.'/FD-001?version=1')->assertNoContent();
    $s->viewer->get(FINDINGS.'/FD-001')->assertNotFound();
    $s->viewer->get(FINDINGS)->assertJsonPath('counts.all', 0);
    expect(DB::table('findings')->whereNull('deleted_at')->count())->toBe(0)->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('finding_citations')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('audit_log')->where('entity_type', 'findings')->where('action', 'deleted')->count())->toBe(2);
});

it('shows only the code of Restricted Evidence to members not named on it and still counts it for support', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    $s->analyst->post(FINDINGS, ['statement' => 'x', 'citations' => [['target' => 'EV-001', 'locator' => 'row 4', 'excerpt' => 'pw=hunter2']]])->assertCreated();
    $s->lead->put('/api/incidents/INC-0001/evidence/EV-001/restriction', ['named_members' => ['lead']])->assertOk();

    $seen = $s->viewer->get(FINDINGS.'/FD-001')->assertOk()
        ->assertJsonPath('citations.0.target', 'EV-001')->assertJsonPath('citations.0.restricted', true)
        ->assertJsonPath('citations.0.label', '')->assertJsonPath('citations.0.locator', '')->assertJsonPath('citations.0.excerpt', '')
        ->assertJsonPath('supported', true);
    expect(str_contains((string) $seen->getContent(), 'hunter2'))->toBeFalse()->and(str_contains((string) $seen->getContent(), 'Log EV-001'))->toBeFalse();
    $s->lead->get(FINDINGS.'/FD-001')->assertJsonPath('citations.0.excerpt', 'pw=hunter2')->assertJsonPath('citations.0.restricted', false);
    expect(str_contains((string) $s->viewer->get('/api/incidents/INC-0001/audit')->getContent(), 'hunter2'))->toBeFalse();
});

it('orders the list by latest change, including Citations', function (): void {
    $s = ObservationScene::make();
    ObservationScene::evidence();
    Date::setTestNow(now()->subDay());
    $s->analyst->post(FINDINGS, ['statement' => 'first']);
    $s->analyst->post(FINDINGS, ['statement' => 'second']);
    Date::setTestNow();

    $s->analyst->post(FINDINGS.'/FD-001/citations', ['target' => 'EV-001'])->assertCreated();

    expect(Json::column($s->viewer->get(FINDINGS), 'code', 'items'))->toBe(['FD-001', 'FD-002']);
});
