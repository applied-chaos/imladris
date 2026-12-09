<?php

declare(strict_types=1);

namespace App\Observations;

use App\Evidence\EvidenceItem;
use App\Evidence\Reference;

/** The place in one Evidence Item an Observation was read from. */
final readonly class EvidenceCitation
{
    public function __construct(public EvidenceItem $item, public Reference $reference) {}
}
