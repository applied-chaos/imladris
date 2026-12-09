<?php

declare(strict_types=1);

namespace App\Data;

use App\Investigations\InvestigationStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** Props of the Investigations list page: the Incident, its first 200 Investigations by reference, whether more exist, and the status filter in force. */
#[TypeScript]
final class InvestigationListData extends Data
{
    /** @param list<InvestigationData> $items */
    public function __construct(
        public IncidentData $incident,
        #[DataCollectionOf(InvestigationData::class)]
        public array $items,
        public bool $truncated,
        public ?InvestigationStatus $status,
    ) {}
}
