<?php

declare(strict_types=1);

namespace App\Data;

use App\Estate\StateDimension;
use App\Estate\StateValue;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One dimension of one Entity. `value` is the `current` accepted State Assertion's value, or `unknown` when none is accepted (and
 * then `current` is null): no evidence of compromise is `investigated_no_evidence`, never clean. `pending` are proposals waiting
 * for review (never reviewed, or accepted but with changed support), newest first.
 */
#[TypeScript]
final class EstateStateData extends Data
{
    /** @param list<EstateAssertionData> $pending */
    public function __construct(
        public StateDimension $dimension,
        public StateValue $value,
        public ?EstateAssertionData $current,
        #[DataCollectionOf(EstateAssertionData::class)]
        public array $pending,
    ) {}
}
