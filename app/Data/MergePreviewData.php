<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MergePreviewData extends Data
{
    /**
     * @param  list<MergeFieldData>  $fields
     * @param  list<MergeMoveData>  $moves
     * @param  list<ProposedMoveData>  $proposed  moving claims still awaiting review; a Merge keeps their Review State
     */
    public function __construct(
        public ObservationData $survivor,
        public ObservationData $absorbed,
        #[DataCollectionOf(MergeFieldData::class)]
        public array $fields,
        #[DataCollectionOf(MergeMoveData::class)]
        public array $moves,
        #[DataCollectionOf(ProposedMoveData::class)]
        public array $proposed,
    ) {}
}
