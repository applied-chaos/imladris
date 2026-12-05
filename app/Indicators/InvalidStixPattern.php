<?php

declare(strict_types=1);

namespace App\Indicators;

use RuntimeException;

final class InvalidStixPattern extends RuntimeException
{
    /** @param int $column 1-based byte offset of the problem in the pattern */
    public function __construct(string $message, public readonly int $column)
    {
        parent::__construct($message);
    }
}
