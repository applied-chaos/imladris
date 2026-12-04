<?php

declare(strict_types=1);

namespace App\Records;

final readonly class Marking
{
    public function __construct(public Tlp $tlp, public Pap $pap, public bool $tlpInherited, public bool $papInherited) {}
}
