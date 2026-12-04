<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Citations\Stance;
use App\Findings\Support\Node;
use App\Findings\Support\NodeKind;
use App\Findings\Support\SupportCitation;
use App\Findings\Support\SupportGraph;
use App\Records\ReviewState;

/** A support graph in which FD-001 cites RL-001 and EV-001, and RL-001 cites EV-001 and is about HO-001. */
final readonly class SupportScene
{
    public function __construct(public SupportGraph $graph, public Node $fd, public Node $rl, public Node $ev, public Node $ho) {}

    public static function make(ReviewState $relationship = ReviewState::Accepted, ReviewState $host = ReviewState::Accepted): self
    {
        $fd = new Node(NodeKind::Finding, 'fd');
        $rl = new Node(NodeKind::Relationship, 'rl');
        $ev = new Node(NodeKind::Evidence, 'ev');
        $ho = new Node(NodeKind::Observation, 'ho');
        $graph = new SupportGraph(
            codes: [$fd->key() => 'FD-001', $rl->key() => 'RL-001', $ev->key() => 'EV-001', $ho->key() => 'HO-001'],
            citations: ['fd' => [new SupportCitation($rl, Stance::Supports), new SupportCitation($ev, Stance::Supports)], 'rl' => [new SupportCitation($ev, Stance::Supports)]],
            states: [$rl->key() => $relationship, $ho->key() => $host],
            needs: ['rl' => [$ho]],
        );

        return new self($graph, $fd, $rl, $ev, $ho);
    }

    /** FD-001 supported by `$supporting` Evidence and refuted by `$refuting` Relationships in `$refuter`. */
    public static function refuted(int $supporting, ReviewState $refuter, int $refuting = 1): self
    {
        $fd = new Node(NodeKind::Finding, 'fd');
        $codes = [$fd->key() => 'FD-001'];
        $links = [];
        $states = [];
        for ($i = 0; $i < $supporting; $i++) {
            $codes["evidence:s{$i}"] = "EV-00{$i}";
            $links[] = new SupportCitation(new Node(NodeKind::Evidence, "s{$i}"), Stance::Supports);
        }
        for ($i = 0; $i < $refuting; $i++) {
            $rl = new Node(NodeKind::Relationship, "r{$i}");
            $codes[$rl->key()] = "RL-00{$i}";
            $states[$rl->key()] = $refuter;
            $links[] = new SupportCitation($rl, Stance::Refutes);
        }

        return new self(new SupportGraph(codes: $codes, citations: ['fd' => $links], states: $states), $fd, new Node(NodeKind::Relationship, 'r0'), new Node(NodeKind::Evidence, 's0'), new Node(NodeKind::Observation, 'ho'));
    }
}
