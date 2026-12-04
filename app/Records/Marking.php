<?php

declare(strict_types=1);

namespace App\Records;

/** A record's effective TLP and PAP. */
final readonly class Marking
{
    public function __construct(public Tlp $tlp, public Pap $pap) {}
}
