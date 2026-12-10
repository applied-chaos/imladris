<?php

declare(strict_types=1);

namespace App\Reviews;

/** How many distinct Evidence Objects lie behind an Assertion's supporting Observations (Glossary). */
final readonly class IndependentSupport
{
    public function __construct(public int $evidenceObjects, public int $supportingObservations, public bool $singleSource) {}
}
