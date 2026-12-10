<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\Retraction;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The withdrawal of an Observation: why, who and when, and the Observation that replaces it when one was named. The Observation itself is unchanged. */
#[TypeScript]
final class RetractionData extends Data
{
    public function __construct(
        public string $id,
        public string $observation_id,
        public string $observation,
        public string $reason,
        public ?string $replaced_by_id,
        public ?string $replaced_by,
        public string $retracted_by,
        public string $retracted_at,
    ) {}

    /** Load `observation`, `replacement` and `retractor` first. */
    public static function fromRetraction(Retraction $retraction): self
    {
        return new self(
            $retraction->id,
            $retraction->observation_id,
            $retraction->observation->reference,
            $retraction->reason,
            $retraction->replaced_by_id,
            $retraction->replacement?->reference,
            $retraction->retractor->username,
            $retraction->retracted_at->toIso8601String(),
        );
    }
}
