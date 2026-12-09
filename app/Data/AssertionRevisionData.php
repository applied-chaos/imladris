<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\AssertionType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Revision of an Assertion: its whole content at that point, who recorded it, in which Agent Run and why. */
#[TypeScript]
final class AssertionRevisionData extends Data
{
    /**
     * @param  array<string, mixed>|null  $details
     * @param  list<MitreTechniqueData>  $mitre_techniques
     * @param  list<AssertionLinkData>  $links
     */
    public function __construct(
        public string $id,
        public int $number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $agent_run_id,
        public ?string $reason,
        public AssertionType $type,
        public int $type_schema_version,
        public string $statement,
        public ?array $details,
        public ?AssertionEntityData $subject,
        public ?AssertionEntityData $object,
        public AssertionTimeData $occurred,
        #[DataCollectionOf(MitreTechniqueData::class)]
        public array $mitre_techniques,
        public bool $withdrawn,
        #[DataCollectionOf(AssertionLinkData::class)]
        public array $links,
    ) {}
}
