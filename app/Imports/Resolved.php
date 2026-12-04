<?php

declare(strict_types=1);

namespace App\Imports;

/** The record a bundle id became: later records refer to it by its code. */
final readonly class Resolved
{
    public function __construct(public RecordType $type, public string $code, public string $id) {}
}
