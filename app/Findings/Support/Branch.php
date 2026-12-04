<?php

declare(strict_types=1);

namespace App\Findings\Support;

/** One step of the walk down a claim's supporting Citations. */
final readonly class Branch
{
    /**
     * @param  bool  $counted  a proposed claim is shown but does not count until accepted
     * @param  bool  $ok  every counted chain below ends in Evidence
     * @param  list<self>  $children
     * @param  list<self>  $needs  the Observations the claim is about, when one of them stops it
     */
    public function __construct(
        public Node $node,
        public bool $counted,
        public bool $ok,
        public ?BranchEnd $end,
        public array $children = [],
        public array $needs = [],
    ) {}
}
