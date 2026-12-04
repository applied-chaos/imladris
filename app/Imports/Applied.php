<?php

declare(strict_types=1);

namespace App\Imports;

use App\Records\Record;

/** What a handler made of one bundle record. */
final readonly class Applied
{
    /** @param list<string> $warnings */
    public function __construct(public Record $record, public string $code, public Outcome $outcome, public array $warnings = []) {}
}
