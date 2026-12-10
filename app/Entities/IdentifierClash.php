<?php

declare(strict_types=1);

namespace App\Entities;

use RuntimeException;

/** An identifier is already active on another Entity in an overlapping window (ADR 0047); `matches` says which. */
final class IdentifierClash extends RuntimeException
{
    /** @param list<IdentifierMatch> $matches */
    public function __construct(public readonly array $matches)
    {
        parent::__construct('An identifier is already active on another Entity in an overlapping window. Use that Entity, or end its identifier first.');
    }
}
