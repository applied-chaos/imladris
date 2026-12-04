<?php

declare(strict_types=1);

use App\Citations\Stance;
use App\Data\SupportData;
use App\Findings\Support\BranchEnd;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\Problem;
use App\Findings\Support\SupportCitation;
use App\Findings\Support\Supporter;
use App\Findings\Support\SupportGraph;
use App\Findings\Support\SupportState;
use App\Records\ReviewState;
use Tests\Support\SupportScene;

function judge(SupportScene $scene, ?Node $claim = null): SupportData
{
    return (new Supporter)->evaluate($scene->graph, $claim ?? $scene->fd);
}

it('is supported when every chain ends in Evidence', function (): void {
    $out = judge(SupportScene::make());

    expect($out->supported)->toBeTrue()->and($out->state)->toBe(SupportState::Supported)->and($out->problems)->toBe([])
        ->and($out->tree->children[0]->children[0]->end)->toBe(BranchEnd::Evidence);
});

it('is unsupported with nothing cited and says so', function (): void {
    $fd = new Node(NodeKind::Finding, 'fd');
    $graph = new SupportGraph(codes: [$fd->key() => 'FD-001']);

    $out = (new Supporter)->evaluate($graph, $fd);

    expect($out->state)->toBe(SupportState::Unsupported)->and($out->problems[0]->kind)->toBe(Problem::NoEvidence)
        ->and($out->problems[0]->detail)->toBe('no Evidence: FD-001 cites nothing')->and($out->problems[0]->path)->toBe(['FD-001']);
});

it('breaks on a rejected link and names who rejected it', function (): void {
    $s = SupportScene::make(relationship: ReviewState::Rejected);
    $s->graph->rejecters[$s->rl->key()] = 'ann';

    $out = judge($s);

    expect($out->supported)->toBeFalse()->and($out->problems)->toHaveCount(1)
        ->and($out->problems[0]->kind)->toBe(Problem::Rejected)->and($out->problems[0]->path)->toBe(['FD-001', 'RL-001'])
        ->and($out->problems[0]->detail)->toBe('rejected link: RL-001 rejected by ann');
});

it('shows a proposed link but does not count it, and it does not break support', function (): void {
    $out = judge(SupportScene::make(relationship: ReviewState::Proposed));

    expect($out->supported)->toBeTrue()->and($out->counted_links)->toBe(1)->and($out->problems)->toBe([])
        ->and($out->tree->children[0]->counted)->toBeFalse();
});

it('leaves a Finding resting only on proposed links unsupported, with both reasons', function (): void {
    $s = SupportScene::make(relationship: ReviewState::Proposed);
    $s->graph->citations['fd'] = [new SupportCitation($s->rl, Stance::Supports)];

    $out = judge($s);

    expect($out->supported)->toBeFalse()->and(array_map(static fn ($p) => $p->kind, $out->problems))->toBe([Problem::NoEvidence, Problem::Proposed]);
});

it('breaks a chain through a claim about a rejected Observation', function (): void {
    $s = SupportScene::make(host: ReviewState::Rejected);
    $s->graph->rejecters[$s->ho->key()] = 'bo';

    $out = judge($s);

    expect($out->supported)->toBeFalse()->and($out->problems[0]->path)->toBe(['FD-001', 'RL-001', 'HO-001'])
        ->and($out->problems[0]->detail)->toBe('rejected link: HO-001 rejected by bo');
});

it('shows a claim about a proposed Observation without counting it', function (): void {
    $s = SupportScene::make(host: ReviewState::Proposed);

    $out = judge($s);

    expect($out->supported)->toBeTrue()->and($out->counted_links)->toBe(1)->and($out->problems)->toBe([])
        ->and($out->tree->children[0]->code)->toBe('RL-001')->and($out->tree->children[0]->counted)->toBeFalse()
        ->and($out->tree->children[0]->children[0]->code)->toBe('HO-001');

    $s->graph->citations['fd'] = [new SupportCitation($s->rl, Stance::Supports)];
    expect(judge($s)->problems[1]->detail)->toBe('proposed link: HO-001, not counted until accepted');
});

it('judges a claim as accepted but not the Observation it is about when that is rejected', function (): void {
    $s = SupportScene::make(relationship: ReviewState::Proposed, host: ReviewState::Proposed);
    expect(judge($s, $s->rl)->supported)->toBeTrue();

    $s->graph->states[$s->ho->key()] = ReviewState::Rejected;
    expect(judge($s, $s->rl)->supported)->toBeFalse();
});

it('flags a cycle through the whole loop', function (): void {
    $a = new Node(NodeKind::Finding, 'a');
    $b = new Node(NodeKind::Finding, 'b');
    $graph = new SupportGraph(codes: [$a->key() => 'FD-001', $b->key() => 'FD-002'], citations: ['a' => [new SupportCitation($b, Stance::Supports)], 'b' => [new SupportCitation($a, Stance::Supports)]]);

    $out = (new Supporter)->evaluate($graph, $a);

    expect($out->supported)->toBeFalse()->and($out->problems[0]->kind)->toBe(Problem::Cycle)
        ->and($out->problems[0]->path)->toBe(['FD-001', 'FD-002', 'FD-001'])->and($out->problems[0]->detail)->toBe('cycle: FD-001 → FD-002 → FD-001');
});

it('is refuted when counted refutations at least match counted support, and not otherwise', function (): void {
    $one = judge(SupportScene::refuted(1, ReviewState::Accepted));
    expect($one->state)->toBe(SupportState::Refuted)->and($one->supported)->toBeTrue()->and($one->refuted_by[0]->code)->toBe('RL-000');

    $outweighed = judge(SupportScene::refuted(3, ReviewState::Accepted));
    expect($outweighed->state)->toBe(SupportState::Supported)->and($outweighed->refuted_by)->toHaveCount(1);

    expect(judge(SupportScene::refuted(2, ReviewState::Accepted, refuting: 2))->state)->toBe(SupportState::Refuted);
});

it('counts neither a rejected nor a proposed refuter', function (ReviewState $state): void {
    $out = judge(SupportScene::refuted(1, $state));

    expect($out->state)->toBe(SupportState::Supported)->and($out->refuted_by)->toBe([]);
})->with([ReviewState::Rejected, ReviewState::Proposed]);

it('does not let a refuter about an unaccepted Observation refute', function (): void {
    $s = SupportScene::make(host: ReviewState::Proposed);
    $s->graph->citations['fd'] = [new SupportCitation($s->ev, Stance::Supports), new SupportCitation($s->rl, Stance::Refutes)];

    expect(judge($s)->refuted_by)->toBe([]);

    $s->graph->states[$s->ho->key()] = ReviewState::Accepted;
    expect(judge($s)->refuted_by[0]->code)->toBe('RL-001');
});
