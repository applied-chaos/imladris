<?php

declare(strict_types=1);

namespace App\Data;

use App\Estate\StateDimension;
use App\Estate\StateValue;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One dimension of one Entity: `value` is the `current` accepted State Assertion's, else `unknown` (no evidence of compromise is `investigated_no_evidence`, never clean).
 * `pending` are proposals waiting for review, newest first. `conflicts` are the latest accepted readings of other Incidents that say something else than `current`, newest first; any means the Incidents disagree.
 */
#[TypeScript]
final class EstateStateData extends Data
{
    /**
     * @param  list<EstateAssertionData>  $pending
     * @param  list<EstateAssertionData>  $conflicts
     */
    public function __construct(
        public StateDimension $dimension,
        public StateValue $value,
        public ?EstateAssertionData $current,
        #[DataCollectionOf(EstateAssertionData::class)]
        public array $pending,
        #[DataCollectionOf(EstateAssertionData::class)]
        public array $conflicts,
    ) {}
}
