<?php

declare(strict_types=1);

namespace App\Graph;

/** Breadth-first reach of a node in an undirected graph, with optional single-hop expansions. */
final readonly class Neighbourhood
{
    /**
     * @param  array<string, int>  $depths  node id to hops from the root
     * @param  int  $nextHopAdds  nodes one more hop would reveal, before expansion
     */
    public function __construct(public array $depths, public int $nextHopAdds) {}

    /**
     * @param  iterable<array{string, string}>  $edges
     * @return array<string, array<string, true>>
     */
    public static function adjacency(iterable $edges): array
    {
        $out = [];
        foreach ($edges as [$a, $b]) {
            $out[$a][$b] = true;
            $out[$b][$a] = true;
        }

        return $out;
    }

    /**
     * @param  array<string, array<string, true>>  $adjacent
     * @param  list<string>  $expand
     */
    public static function reach(array $adjacent, string $root, int $depth, array $expand = []): self
    {
        $depths = [$root => 0];
        $frontier = [$root];
        for ($hop = 1; $hop <= $depth; $hop++) {
            $frontier = self::unseen($adjacent, $frontier, $depths);
            foreach ($frontier as $node) {
                $depths[$node] = $hop;
            }
        }
        $nextHopAdds = count(self::unseen($adjacent, $frontier, $depths));
        foreach ($expand as $node) {
            if (! isset($depths[$node])) {
                continue;
            }
            foreach (self::unseen($adjacent, [$node], $depths) as $opened) {
                $depths[$opened] = $depths[$node] + 1;
            }
        }

        return new self($depths, $nextHopAdds);
    }

    /**
     * @param  array<string, array<string, true>>  $adjacent
     * @param  list<string>  $from
     * @param  array<string, int>  $seen
     * @return list<string>
     */
    public static function unseen(array $adjacent, array $from, array $seen): array
    {
        $found = [];
        foreach ($from as $node) {
            foreach (array_keys($adjacent[$node] ?? []) as $n) {
                if (! isset($seen[$n])) {
                    $found[$n] = true;
                }
            }
        }

        return array_map(strval(...), array_keys($found));
    }
}
