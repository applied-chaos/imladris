<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RetentionOverviewData extends Data
{
    /**
     * @param  list<int>  $allowed_years
     * @param  list<ClosedIncidentData>  $closed  closed Incidents and purged ones, newest code first
     * @param  list<TombstoneData>  $tombstones  newest purge first
     */
    public function __construct(
        public int $default_years,
        public array $allowed_years,
        #[DataCollectionOf(ClosedIncidentData::class)]
        public array $closed,
        #[DataCollectionOf(TombstoneData::class)]
        public array $tombstones,
    ) {}
}
