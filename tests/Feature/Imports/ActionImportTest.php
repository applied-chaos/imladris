<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Tests\Support\Bundles;
use Tests\Support\ObservationScene;

/**
 * A Host, a done action on it citing EV-001, a planned one mitigating an Attack Pattern, and a Finding citing the first.
 *
 * @param  list<array{relation: string, code: string}>  $targets  of the done action
 * @return array<string, mixed>
 */
function actionBundle(string $sha, string $source = 'EDR export', string $name = 'Isolate fs-01', array $targets = [['relation' => 'remediates', 'code' => 'h1']]): array
{
    return Bundles::make([
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'Containment completed', 'citations' => [['target' => 'a1']]],
        ['type' => 'course_of_action', 'id' => 'a1', 'name' => $name, 'status' => 'done', 'done_at' => '2026-12-01T10:00:00Z', 'owner' => 'analyst', 'targets' => $targets, 'citations' => [['evidence' => 'EV-001', 'sha256' => $sha]]],
        ['type' => 'course_of_action', 'id' => 'a2', 'name' => 'Train staff', 'due' => '2026-12-31', 'targets' => [['relation' => 'mitigates', 'code' => 'T1566']]],
        Bundles::host('h1', 'fs-01'),
    ], $source);
}

function actionScene(): ObservationScene
{
    $s = ObservationScene::make();
    $s->lead->post('/api/reference-data', ['kind' => 'attack_pattern', 'name' => 'Phishing', 'external_id' => 'T1566'])->assertCreated();

    return $s;
}

it('loads Courses of Action with targets, status, owner and Citations, and a Finding that cites one', function (): void {
    $s = actionScene();
    $sha = ObservationScene::evidence()->sha256;

    Bundles::push($s->analyst, actionBundle($sha))->assertCreated()->assertJsonPath('batch.records', 4)->assertJsonPath('batch.created', 4);

    $s->get('actions/CA-001')->assertOk()->assertJsonPath('action.name', 'Isolate fs-01')->assertJsonPath('action.status', 'done')->assertJsonPath('action.done_at', '2026-12-01T10:00:00Z')
        ->assertJsonPath('action.owner', 'analyst')->assertJsonPath('action.targets.0.code', 'HO-001')->assertJsonPath('action.support', 'supported')->assertJsonPath('citations.0.evidence', 'EV-001');
    $s->get('actions/CA-002')->assertOk()->assertJsonPath('action.status', 'planned')->assertJsonPath('action.due', '2026-12-31')->assertJsonPath('action.targets.0.code', 'T1566')->assertJsonPath('action.targets.0.reference', true);
    expect(DB::table('finding_citations')->where('target_type', 'course_of_action')->count())->toBe(1);
    $s->get('imports/IM-001/records?type=course_of_action')->assertOk()->assertJsonPath('items.0.code', 'CA-001')->assertJsonPath('items.0.record', 'Isolate fs-01');
});

it('matches an existing action on lower-cased name and target codes, adding new Citations', function (): void {
    $s = actionScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, actionBundle($sha))->assertCreated();

    $again = actionBundle($sha, 'second source', 'ISOLATE FS-01', [['relation' => 'remediates', 'code' => 'HO-001']]);
    Bundles::push($s->analyst, $again)->assertCreated()->assertJsonPath('batch.created', 0)->assertJsonPath('batch.matched', 4);
    expect(DB::table('course_of_actions')->count())->toBe(2);

    $other = actionBundle($sha, 'third source', targets: []);
    Bundles::push($s->analyst, $other)->assertCreated()->assertJsonPath('batch.created', 1);
    expect(DB::table('course_of_actions')->count())->toBe(3);
});

it('honours review_state for people only, an Agent\'s start proposed', function (): void {
    $s = actionScene();
    $bundle = Bundles::make([['type' => 'course_of_action', 'id' => 'a1', 'name' => 'Idea', 'review_state' => 'proposed']]);
    Bundles::push($s->analyst, $bundle)->assertCreated();
    $s->agent->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([['type' => 'course_of_action', 'id' => 'a2', 'name' => 'Agent idea', 'review_state' => 'accepted']], 'agent'), JSON_THROW_ON_ERROR))->assertCreated();

    expect(DB::table('course_of_actions')->orderBy('code')->pluck('review_state', 'name')->all())->toBe(['Idea' => 'proposed', 'Agent idea' => 'proposed']);
});

/** @param array<string, mixed> $record */
function actionProblems(ObservationScene $s, array $record): string
{
    $records = [['type' => 'course_of_action', 'id' => 'a1', 'name' => 'X', ...$record]];

    return Bundles::problems(Bundles::push($s->analyst, Bundles::make($records))->assertUnprocessable());
}

it('refuses bad records naming them', function (): void {
    $s = actionScene();
    expect(actionProblems($s, ['status' => 'finished']))->toContain('record a1')
        ->and(actionProblems($s, ['targets' => [['relation' => 'mitigates', 'code' => 'HO-009']]]))->toContain('record a1')
        ->and(actionProblems($s, ['owner' => 'outsider']))->toContain('record a1')
        ->and(actionProblems($s, ['name' => '']))->toContain('record a1')
        ->and(DB::table('course_of_actions')->count())->toBe(0);
});

it('rolls actions back and restores them, Hosts first, and previews others\' actions on the Import\'s Hosts', function (): void {
    $s = actionScene();
    $sha = ObservationScene::evidence()->sha256;
    Bundles::push($s->analyst, actionBundle($sha))->assertCreated();
    $im = '/api/incidents/INC-0001/imports/IM-001';
    $s->viewer->get("{$im}/rollback-preview")->assertOk()->assertJsonPath('counts.course_of_action', 2);
    $s->analyst->post("{$im}/rollback", ['confirm' => 'IM-001'])->assertOk();

    expect(DB::table('course_of_actions')->whereNull('deleted_at')->count())->toBe(0)->and(DB::table('course_of_action_targets')->whereNull('deleted_at')->count())->toBe(0)
        ->and(DB::table('citations')->whereNull('deleted_at')->count())->toBe(0);
    $s->analyst->post("{$im}/records/CA-001/restore")->assertConflict();
    $s->analyst->post("{$im}/records/HO-001/restore")->assertOk();
    $s->analyst->post("{$im}/records/CA-001/restore")->assertOk();
    $s->analyst->post("{$im}/records/CA-002/restore")->assertOk();
    expect(DB::table('course_of_actions')->whereNull('deleted_at')->count())->toBe(2)->and(DB::table('course_of_action_targets')->whereNull('deleted_at')->count())->toBe(2);
});

it('previews an action by someone else that targets an Observation the Import created', function (): void {
    $s = actionScene();
    Bundles::push($s->analyst, Bundles::make([Bundles::host('h1', 'fs-01')]))->assertCreated();
    $s->lead->post('/api/incidents/INC-0001/actions', ['name' => 'Lead plan', 'targets' => [['relation' => 'remediates', 'code' => 'HO-001']]])->assertCreated();

    $s->viewer->get('/api/incidents/INC-0001/imports/IM-001/rollback-preview')->assertOk()->assertJsonPath('dependents.0.claim', 'CA-001')->assertJsonPath('dependents.0.cites', 'HO-001');
});

it('accepts proposed actions of an Agent Import: planned ones at once, done ones when Supported', function (): void {
    $s = actionScene();
    $sha = ObservationScene::evidence()->sha256;
    $s->agent->postRaw(Bundles::IMPORTS, json_encode(actionBundle($sha, 'agent'), JSON_THROW_ON_ERROR))->assertCreated();

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk();
    expect(DB::table('course_of_actions')->pluck('review_state', 'code')->all())->toBe(['CA-001' => 'accepted', 'CA-002' => 'accepted']);
});
