<?php

declare(strict_types=1);

namespace App\Findings\Support;

use App\Citations\Stance;
use App\Models\PrincipalKind;
use App\Records\ReviewState;

/**
 * The input to `Supporter`, with no database access. Keys are `Node::key()`; links and needs are keyed by the claim's id.
 *
 * `needs` are the Observations a claim is about (a Relationship's ends): one that is rejected breaks a chain through the
 * claim, one that is proposed leaves the claim uncounted.
 */
final class SupportGraph
{
    /**
     * @param  array<string, string>  $codes
     * @param  array<string, string>  $labels
     * @param  array<string, list<Link>>  $links
     * @param  array<string, ReviewState>  $states  absent means accepted (Evidence)
     * @param  array<string, string>  $rejecters  claim to the username of who rejected it
     * @param  array<string, array{string, PrincipalKind}>  $authors  claim to its Author's username and kind
     * @param  array<string, list<Node>>  $needs
     */
    public function __construct(
        public array $codes = [],
        public array $labels = [],
        public array $links = [],
        public array $states = [],
        public array $rejecters = [],
        public array $authors = [],
        public array $needs = [],
    ) {}

    public function code(Node $node): string
    {
        return $this->codes[$node->key()] ?? $node->id;
    }

    public function state(Node $node): ReviewState
    {
        return $this->states[$node->key()] ?? ReviewState::Accepted;
    }

    /** @return list<Link> */
    public function linksOf(Node $claim): array
    {
        return $this->links[$claim->id] ?? [];
    }

    /** The Observation a claim is about that stops it counting: rejected before proposed. */
    public function blocker(Node $claim): ?Node
    {
        $unaccepted = array_values(array_filter($this->needs[$claim->id] ?? [], fn (Node $n): bool => $this->state($n) !== ReviewState::Accepted));
        usort($unaccepted, fn (Node $a, Node $b): int => ($this->state($a) !== ReviewState::Rejected) <=> ($this->state($b) !== ReviewState::Rejected));

        return $unaccepted[0] ?? null;
    }

    /**
     * Findings whose supporting chains pass through `$claim`, directly or not.
     *
     * @return list<string> Finding ids
     */
    public function reliantFindings(Node $claim): array
    {
        $reliant = [];
        $frontier = [$claim->id => true];
        while ($frontier !== []) {
            $found = [];
            foreach ($this->links as $holder => $links) {
                foreach ($links as $link) {
                    if ($link->stance === Stance::Supports && isset($frontier[$link->target->id])) {
                        $found[$holder] = true;
                    }
                }
            }
            foreach ($this->needs as $holder => $needed) {
                foreach ($needed as $node) {
                    if (isset($frontier[$node->id])) {
                        $found[$holder] = true;
                    }
                }
            }
            $frontier = array_diff_key($found, $reliant, [$claim->id => true]);
            $reliant += $found;
        }
        $findings = [];
        foreach ($this->codes as $key => $code) {
            $id = str_starts_with($key, NodeKind::Finding->value.':') ? substr($key, strlen(NodeKind::Finding->value) + 1) : null;
            if ($id !== null && isset($reliant[$id]) && $id !== $claim->id) {
                $findings[] = $id;
            }
        }

        return $findings;
    }
}
