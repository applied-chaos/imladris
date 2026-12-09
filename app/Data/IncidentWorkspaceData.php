<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** First-render props of the Incident workspace: every Incident the caller may see, and the selected one with its grants. */
#[TypeScript]
final class IncidentWorkspaceData extends Data
{
    /**
     * @param  list<IncidentData>  $incidents
     * @param  list<RoleGrantData>  $grants
     */
    public function __construct(
        #[DataCollectionOf(IncidentData::class)]
        public array $incidents,
        public ?IncidentData $selected,
        #[DataCollectionOf(RoleGrantData::class)]
        public array $grants,
        public bool $can_create_top_level,
    ) {}
}
