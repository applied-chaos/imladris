<?php

declare(strict_types=1);

namespace App\Entities;

use RuntimeException;

/** A merge, split or revision the Entity's merge state forbids (ADR 0047). */
final class MergeRefused extends RuntimeException
{
    public function __construct(public readonly MergeRefusal $refusal)
    {
        parent::__construct($refusal->message());
    }
}
