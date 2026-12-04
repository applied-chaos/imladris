<?php

declare(strict_types=1);

namespace App\Imports;

/** What submitting a bundle produced: `alreadyImported` when the same bytes already stand and nothing changed. */
final readonly class Submission
{
    public function __construct(public Import $import, public bool $alreadyImported) {}
}
