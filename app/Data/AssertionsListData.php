<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\AssertionType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the Assertions list page: the Incident, its first 200 Assertions by reference, whether more exist, and the type filter in force. */
#[TypeScript]
final class AssertionsListData extends Data
{
    /** @param list<AssertionData> $items */
    public function __construct(
        public IncidentData $incident,
        #[DataCollectionOf(AssertionData::class)]
        public array $items,
        public bool $truncated,
        public ?AssertionType $type,
    ) {}
}
