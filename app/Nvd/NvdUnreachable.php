<?php

declare(strict_types=1);

namespace App\Nvd;

use RuntimeException;
use Throwable;

final class NvdUnreachable extends RuntimeException
{
    public function __construct(string $reason, ?Throwable $previous = null)
    {
        parent::__construct("NVD could not be reached ({$reason})", 0, $previous);
    }
}
