<?php

declare(strict_types=1);

namespace App\Data;

use App\Findings\Support\SupportState;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Whether the chains of a claim's supporting Citations end in Evidence, and why not when they do not. */
#[TypeScript]
final class SupportData extends Data
{
    /**
     * @param  bool  $supported  every counted chain ends in Evidence
     * @param  list<SupportProblemData>  $problems
     * @param  list<RefutationData>  $refuted_by  refuting Citations that count
     */
    public function __construct(
        public SupportState $state,
        public bool $supported,
        public bool $refuted,
        public int $counted_links,
        #[DataCollectionOf(SupportProblemData::class)]
        public array $problems,
        #[DataCollectionOf(RefutationData::class)]
        public array $refuted_by,
        public SupportNodeData $tree,
    ) {}
}
