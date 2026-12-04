<?php

declare(strict_types=1);

namespace App\Findings\Support;

use App\Citations\Stance;
use App\Data\RefutationData;
use App\Data\SupportData;
use App\Data\SupportNodeData;
use App\Data\SupportProblemData;
use App\Records\ReviewState;

/**
 * Support (GLOSSARY): every chain of a claim's supporting Citations ends in Evidence, with no cycle and no rejected claim.
 * A proposed claim is shown but not counted, and the judged claim counts as accepted for the walk.
 * Refuted: at least one counted refuting Citation and at least as many as counted supporting ones.
 */
final class Supporter
{
    public function evaluate(SupportGraph $graph, Node $claim): SupportData
    {
        $root = $this->walk($graph, $claim, [], true);
        $countedCitations = count(array_filter($root->children, static fn (Branch $c): bool => $c->counted));
        $refutedBy = [];
        foreach ($graph->citationsOf($claim) as $cite) {
            if ($cite->stance === Stance::Refutes && $graph->state($cite->target) === ReviewState::Accepted && $graph->blocker($cite->target) === null) {
                $refutedBy[] = new RefutationData($graph->code($cite->target), $cite->target->kind, $graph->labels[$cite->target->key()] ?? '');
            }
        }
        $refuted = $refutedBy !== [] && count($refutedBy) >= $countedCitations;

        return new SupportData(
            match (true) {
                $refuted => SupportState::Refuted,
                $root->ok => SupportState::Supported,
                default => SupportState::Unsupported,
            },
            $root->ok,
            $refuted,
            $countedCitations,
            $this->problems($graph, $root, [], $root->ok),
            $refutedBy,
            $this->tree($graph, $root),
        );
    }

    /** @param list<string> $stack ids on the way down, to spot a cycle */
    private function walk(SupportGraph $graph, Node $node, array $stack, bool $root = false): Branch
    {
        if ($node->kind === NodeKind::Evidence) {
            return new Branch($node, true, true, BranchEnd::Evidence);
        }
        $state = $root ? ReviewState::Accepted : $graph->state($node);
        if ($state === ReviewState::Rejected) {
            return new Branch($node, true, false, BranchEnd::Rejected);
        }
        if ($state === ReviewState::Proposed) {
            return new Branch($node, false, false, BranchEnd::Proposed);
        }

        $blocker = $graph->blocker($node);
        $rejected = $blocker !== null && $graph->state($blocker) === ReviewState::Rejected;
        if ($blocker !== null && ! $root) {
            return new Branch($node, $rejected, false, null, [], [new Branch($blocker, $rejected, false, $rejected ? BranchEnd::Rejected : BranchEnd::Proposed)]);
        }
        if (in_array($node->id, $stack, true)) {
            return new Branch($node, true, false, BranchEnd::Cycle);
        }

        $children = [];
        foreach ($graph->citationsOf($node) as $cite) {
            if ($cite->stance === Stance::Supports) {
                $children[] = $this->walk($graph, $cite->target, [...$stack, $node->id]);
            }
        }
        $counted = array_filter($children, static fn (Branch $c): bool => $c->counted);
        $needs = $blocker !== null && $rejected ? [new Branch($blocker, true, false, BranchEnd::Rejected)] : [];
        if ($counted === []) {
            return new Branch($node, true, false, BranchEnd::NoEvidence, $children, $needs);
        }

        return new Branch($node, true, $needs === [] && array_all($counted, static fn (Branch $c): bool => $c->ok), null, $children, $needs);
    }

    /**
     * @param  list<Node>  $path
     * @return list<SupportProblemData>
     */
    private function problems(SupportGraph $graph, Branch $branch, array $path, bool $rootOk): array
    {
        $path = [...$path, $branch->node];
        if ($branch->end === BranchEnd::Evidence || ($branch->end === null && $branch->children === [] && $branch->needs === [])) {
            return [];
        }

        $out = [];
        $problem = $branch->end?->problem();
        if ($problem !== null) {
            if ($problem === Problem::Proposed && $rootOk) {
                return [];
            }
            $out[] = new SupportProblemData($problem, array_map($graph->code(...), $path), $this->describe($graph, $path, $problem));
        }
        foreach ([...$branch->children, ...$branch->needs] as $child) {
            array_push($out, ...$this->problems($graph, $child, $path, $rootOk));
        }

        return $out;
    }

    /** @param non-empty-list<Node> $path */
    private function describe(SupportGraph $graph, array $path, Problem $problem): string
    {
        $last = $path[array_key_last($path)];
        $code = $graph->code($last);

        return match ($problem) {
            Problem::Cycle => 'cycle: '.implode(' → ', array_map($graph->code(...), $path)),
            Problem::Rejected => ($by = $graph->rejecters[$last->key()] ?? null) !== null ? "rejected link: {$code} rejected by {$by}" : "rejected link: {$code}",
            Problem::Proposed => "proposed link: {$code}, not counted until accepted",
            Problem::NoEvidence => $last->kind === NodeKind::Finding && $graph->citationsOf($last) === []
                ? "no Evidence: {$code} cites nothing"
                : "no Evidence: {$code} cites none that supports it",
        };
    }

    private function tree(SupportGraph $graph, Branch $branch): SupportNodeData
    {
        return new SupportNodeData(
            $graph->code($branch->node),
            $branch->node->kind,
            $graph->labels[$branch->node->key()] ?? '',
            $branch->counted,
            $branch->end,
            array_map(fn (Branch $c): SupportNodeData => $this->tree($graph, $c), [...$branch->children, ...$branch->needs]),
        );
    }
}
