<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\RelationshipType;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** What the New Observation page picks from. */
#[TypeScript]
final class ObservationFormData extends Data
{
    /**
     * @param  list<ObservationChoiceData>  $observations
     * @param  list<EvidenceChoiceData>  $evidence
     * @param  list<RelationshipType>  $relationship_types
     */
    public function __construct(
        #[DataCollectionOf(ObservationChoiceData::class)]
        public array $observations,
        #[DataCollectionOf(EvidenceChoiceData::class)]
        public array $evidence,
        public array $relationship_types,
        public bool $agent,
    ) {}
}
