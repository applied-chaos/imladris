<?php

declare(strict_types=1);

namespace App\Reviews;

/**
 * How many distinct Evidence Objects lie behind an Assertion's supporting Observations (Glossary). Repeating one source adds
 * nothing, so `evidenceObjects` is what counts and `supportingObservations` only shows how much repeats it. `singleSource` is
 * the warning: high confidence resting on one Evidence Object or fewer.
 */
final readonly class IndependentSupport
{
    public function __construct(public int $evidenceObjects, public int $supportingObservations, public bool $singleSource) {}
}
