<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\ObservationEvidence;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The place in an Evidence Item an Observation was read from: `reference` is `bytes:a-b`, `lines:a-b` or `record:id`. */
#[TypeScript]
final class ObservationCitationData extends Data
{
    public function __construct(public string $evidence_item_id, public string $evidence_reference, public string $reference) {}

    public static function fromCitation(ObservationEvidence $citation): self
    {
        return new self($citation->evidence_item_id, $citation->item->reference, $citation->reference);
    }
}
