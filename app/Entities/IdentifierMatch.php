<?php

declare(strict_types=1);

namespace App\Entities;

/** An identifier a request asked for, and the one already held (on `$entity`) over an overlapping window. */
final readonly class IdentifierMatch
{
    public function __construct(public EntityIdentifier $requested, public EntityIdentifier $existing, public Entity $entity) {}
}
