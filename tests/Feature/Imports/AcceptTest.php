<?php

declare(strict_types=1);

use App\Imports\RunAccept;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Support\Bundles;
use Tests\Support\Json;
use Tests\Support\ObservationScene;

/** An Agent Import: a Host, an IP, a cited Verdict, a Finding that cites EV-001 and the Verdict, and an unsupported Finding. */
function agentImport(): ObservationScene
{
    $s = ObservationScene::make();
    $evidence = ObservationScene::evidence();
    $cite = [['evidence' => 'EV-001', 'sha256' => $evidence->sha256]];
    $s->agent->postRaw(Bundles::IMPORTS, json_encode(Bundles::make([
        Bundles::host('h1', 'fs-01'),
        ['type' => 'verdict', 'id' => 'v1', 'observation' => 'h1', 'verdict' => 'suspicious', 'citations' => $cite],
        ['type' => 'finding', 'id' => 'f1', 'statement' => 'Supported through the Verdict', 'citations' => [['target' => 'v1']]],
        ['type' => 'finding', 'id' => 'f2', 'statement' => 'Nothing behind this one'],
    ]), JSON_THROW_ON_ERROR))->assertCreated()->assertJsonPath('batch.review_state', 'proposed');

    return $s;
}

it('accepts the proposed claims that are Supported and leaves the rest proposed with the reason', function (): void {
    $s = agentImport();

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk()
        ->assertJsonPath('skipped.0.code', 'FD-002')->assertJsonPath('accepted', ['HO-001', 'VD-001', 'FD-001']);

    expect(true)->toBeTrue()
        ->and(DB::table('findings')->orderBy('code')->pluck('review_state', 'code')->all())->toBe(['FD-001' => 'accepted', 'FD-002' => 'proposed'])
        ->and(DB::table('verdicts')->value('review_state'))->toBe('accepted');
    $s->viewer->get('/api/incidents/INC-0001/imports/IM-001')->assertJsonPath('review_state', 'proposed');
});

it('is repeatable', function (): void {
    $s = agentImport();
    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk();

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk()->assertJsonPath('accepted', [])->assertJsonCount(1, 'skipped');
});

it('is for people who can review, not Viewers or Agents', function (): void {
    $s = agentImport();

    $s->viewer->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertForbidden();
    $s->agent->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertForbidden();
    $s->outsider->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertNotFound();
});

it('marks claims in the review queue with their Import and filters the queue by it', function (): void {
    $s = agentImport();
    $s->agent->post('/api/incidents/INC-0001/findings', ['statement' => 'Agent finding by hand'])->assertCreated();

    $all = Json::column($s->analyst->get('/api/incidents/INC-0001/review')->assertOk(), 'code', 'items');
    $mine = Json::column($s->analyst->get('/api/incidents/INC-0001/review?import=IM-001')->assertOk(), 'code', 'items');

    expect($mine)->toContain('HO-001')->and($mine)->not->toContain('FD-003')->and($all)->toHaveCount(5);
    $s->analyst->get('/api/incidents/INC-0001/review/HO-001')->assertOk()->assertJsonPath('import_code', 'IM-001');
    $s->analyst->get('/api/incidents/INC-0001/review')->assertJsonPath('imports.0.import_code', 'IM-001')->assertJsonPath('imports.0.count', 4);
    $s->analyst->get('/api/incidents/INC-0001/review?import=bogus')->assertUnprocessable();
});

it('reports review totals on the Import that move as claims are reviewed', function (): void {
    $s = agentImport();
    $totals = static fn (): array => Json::row($s->viewer->get('/api/incidents/INC-0001/imports')->assertOk(), '0.review');

    expect($totals())->toBe(['proposed' => 4, 'accepted' => 0, 'rejected' => 0]);

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk();

    expect($totals())->toBe(['proposed' => 1, 'accepted' => 3, 'rejected' => 0]);
});

function acceptRunId(): string
{
    $id = DB::table('import_accept_runs')->value('id');
    assert(is_string($id));

    return $id;
}

it('queues an accept above the threshold, reports progress and finishes with the same outcome', function (): void {
    Queue::fake();
    config(['imports.accept_inline_max' => 1]);
    $s = agentImport();

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertStatus(202)
        ->assertJsonPath('status', 'queued')->assertJsonPath('total', 4)->assertJsonPath('done', 0);
    Queue::assertPushed(RunAccept::class);
    expect(DB::table('findings')->where('review_state', 'accepted')->count())->toBe(0);

    app()->call([new RunAccept(acceptRunId()), 'handle']);

    $s->analyst->get('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk()
        ->assertJsonPath('status', 'succeeded')->assertJsonPath('done', 3)->assertJsonPath('accepted', ['HO-001', 'VD-001', 'FD-001'])
        ->assertJsonPath('skipped.0.code', 'FD-002');
});

it('returns the run in flight instead of starting a second accept', function (): void {
    Queue::fake();
    config(['imports.accept_inline_max' => 1]);
    $s = agentImport();
    $first = $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertStatus(202);

    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertStatus(202)->assertJsonPath('status', 'queued');

    $first->assertJsonPath('total', 4);
    expect(DB::table('import_accept_runs')->count())->toBe(1);
    Queue::assertPushed(RunAccept::class, 1);
});

it('marks a stopped run failed and lets accept run again', function (): void {
    Queue::fake();
    config(['imports.accept_inline_max' => 1]);
    $s = agentImport();
    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertStatus(202);

    (new RunAccept(acceptRunId()))->failed(new RuntimeException('boom'));

    $s->analyst->get('/api/incidents/INC-0001/imports/IM-001/accept')->assertOk()->assertJsonPath('status', 'failed');
    $s->analyst->post('/api/incidents/INC-0001/imports/IM-001/accept')->assertStatus(202);
    expect(DB::table('import_accept_runs')->count())->toBe(2);
});

it('has no accept status before one is requested', function (): void {
    $s = agentImport();

    $s->analyst->get('/api/incidents/INC-0001/imports/IM-001/accept')->assertNotFound();
    $s->viewer->get('/api/incidents/INC-0001/imports/IM-001/accept')->assertForbidden();
});
