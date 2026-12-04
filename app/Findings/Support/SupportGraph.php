<?php

declare(strict_types=1);

namespace App\Findings\Support;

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
}
