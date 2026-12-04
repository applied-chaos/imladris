<?php

declare(strict_types=1);

namespace App\Imports;

use RuntimeException;

/** The bundle does not parse or apply; `problems` name the record or line at fault. */
final class InvalidBundle extends RuntimeException
{
    /** @param non-empty-list<string> $problems */
    public function __construct(public readonly array $problems)
    {
        parent::__construct(implode('; ', $problems));
    }
}
