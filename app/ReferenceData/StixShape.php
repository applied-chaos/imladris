<?php

declare(strict_types=1);

namespace App\ReferenceData;

/** How one Reference Data attribute is carried by the STIX property it maps to. */
enum StixShape
{
    case Strings;
    /** Strings, minus the object's own name on import. */
    case Aliases;
    case Text;
    case Number;
    /** ATT&CK tactics held as kill chain phase names. */
    case Phases;
    case Flag;
}
