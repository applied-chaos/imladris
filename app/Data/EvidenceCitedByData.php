<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The live claims that cite one item of Evidence, by code. A claim that cites it twice appears once per Citation. */
#[TypeScript]
final class EvidenceCitedByData extends Data
{
    /** @param  list<EvidenceCitationData>  $citations */
    public function __construct(
        #[DataCollectionOf(EvidenceCitationData::class)]
        public array $citations,
    ) {}
}
