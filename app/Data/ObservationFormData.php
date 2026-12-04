<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What the New Observation and Add Verdict pages pick from; `observation` is set only on Add Verdict. */
#[TypeScript]
final class ObservationFormData extends Data
{
    /**
     * @param  list<ObservationChoiceData>  $observations
     * @param  list<EvidenceChoiceData>  $evidence
     * @param  list<string>  $relationship_types
     */
    public function __construct(
        #[DataCollectionOf(ObservationChoiceData::class)]
        public array $observations,
        #[DataCollectionOf(EvidenceChoiceData::class)]
        public array $evidence,
        public array $relationship_types,
        public ?ObservationData $observation,
        public ?string $agent_verdict,
        public bool $agent,
    ) {}
}
