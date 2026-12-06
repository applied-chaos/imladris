<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** `items` hold the hash-only stub for Restricted Evidence the viewer is not named on; `filter_error` says why a filter was refused (items are empty then). */
#[TypeScript]
final class EvidenceListPageData extends Data
{
    /** @param list<EvidenceData|RestrictedEvidenceData> $items */
    public function __construct(
        #[LiteralTypeScriptType('(App.Data.EvidenceData | App.Data.RestrictedEvidenceData)[]')]
        public array $items,
        public bool $can_add,
        public string $filter = '',
        public ?string $filter_error = null,
    ) {}
}
