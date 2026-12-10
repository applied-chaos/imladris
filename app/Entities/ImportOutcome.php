<?php

declare(strict_types=1);

namespace App\Entities;

final readonly class ImportOutcome
{
    /** @param list<IdentifierMatch> $matches */
    public function __construct(public ImportStatus $status, public ?Entity $entity = null, public array $matches = []) {}
}
