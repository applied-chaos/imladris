<?php

declare(strict_types=1);

namespace App\Assertions;

use RuntimeException;

final class AssertionRefused extends RuntimeException
{
    /** @param array<string, list<string>>|null $errors */
    public function __construct(public readonly AssertionRefusal $refusal, public readonly ?array $errors = null)
    {
        parent::__construct($refusal->message());
    }
}
