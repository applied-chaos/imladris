<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CourseOfActionListData extends Data
{
    /** @param list<CourseOfActionData> $items in code order; counts cover all actions, not just those listed */
    public function __construct(
        #[DataCollectionOf(CourseOfActionData::class)]
        public array $items,
        public ActionCountsData $counts,
    ) {}
}
