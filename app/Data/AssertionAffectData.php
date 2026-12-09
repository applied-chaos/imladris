<?php

declare(strict_types=1);

namespace App\Data;

use App\Assertions\AffectCause;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Observation under an Assertion that has since been retracted or had its time corrected for clock skew: the Assertion needs
 * reassessing. `via` is the reference of the supporting Assertion it was reached through, null when the Assertion cites it directly.
 */
#[TypeScript]
final class AssertionAffectData extends Data
{
    public function __construct(public AffectCause $cause, public string $observation_reference, public ?string $via, public string $detail) {}
}
