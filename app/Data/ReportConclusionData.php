<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\AssertionType;
use App\Assertions\Confidence;
use App\Reviews\ReviewStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** An accepted Assertion as the report states it. `observations` and `evidence` are references only, so the report reads the same for everyone; Restricted Evidence Items are counted in `restricted_evidence`. */
#[TypeScript]
final class ReportConclusionData extends Data
{
    /**
     * @param  list<MitreTechniqueData>  $mitre_techniques
     * @param  list<string>  $observations  supporting Observation references, in order
     * @param  list<string>  $evidence  Evidence Item references (EVD-n) under them, Restricted Items left out
     */
    public function __construct(
        public string $reference,
        public AssertionType $type,
        public string $statement,
        public int $revision,
        public AssertionTimeData $occurred,
        public ?AssertionEntityData $subject,
        public ?AssertionEntityData $object,
        #[DataCollectionOf(MitreTechniqueData::class)]
        public array $mitre_techniques,
        public ?Confidence $confidence,
        public ReviewStatus $review_status,
        public ?string $reviewed_by,
        public ?string $reviewed_at,
        public IndependentSupportData $independent_support,
        public array $observations,
        public array $evidence,
        public int $restricted_evidence,
    ) {}
}
