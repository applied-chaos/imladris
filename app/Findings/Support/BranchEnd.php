<?php

declare(strict_types=1);

namespace App\Findings\Support;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** How a branch of the support chain stops: in Evidence, or in a Problem. */
#[TypeScript]
enum BranchEnd: string
{
    case Evidence = 'evidence';
    case NoEvidence = 'no_evidence';
    case Cycle = 'cycle';
    case Rejected = 'rejected';
    case Proposed = 'proposed';

    public function problem(): ?Problem
    {
        return Problem::tryFrom($this->value);
    }

    public static function of(Problem $problem): self
    {
        return self::from($problem->value);
    }
}
