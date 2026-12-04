<?php

declare(strict_types=1);

namespace App\Records;

use RuntimeException;

/** A save carried a version other than the stored one; `current` is what is stored now (ADR 0016). */
final class StaleRecord extends RuntimeException
{
    public function __construct(public readonly Record $current)
    {
        parent::__construct('The record changed since you read it. Review the current version and reapply your change.');
    }
}
