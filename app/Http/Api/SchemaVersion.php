<?php

declare(strict_types=1);

namespace App\Http\Api;

/** The request-body schema version every write must state; bump `CURRENT` on a breaking change and keep older versions here while they are supported. */
final class SchemaVersion
{
    public const int CURRENT = 1;

    /** @var list<int> */
    public const array SUPPORTED = [1];
}
