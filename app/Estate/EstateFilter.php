<?php

declare(strict_types=1);

namespace App\Estate;

use App\Entities\EntityKind;
use App\Incidents\Incident;

/**
 * What the Estate overview is narrowed to. `readings` are dimension and value pairs the current reading must equal (`unknown`
 * included); `pending` keeps Entities that have a proposal waiting for review; `incident` counts only that Incident's State Assertions; `vulnerable` keeps Entities with a Vulnerability Instance you may read.
 */
final readonly class EstateFilter
{
    /** @param list<array{StateDimension, StateValue}> $readings */
    public function __construct(
        public ?EntityKind $kind = null,
        public ?string $text = null,
        public ?Incident $incident = null,
        public array $readings = [],
        public bool $pending = false,
        public bool $vulnerable = false,
    ) {}
}
