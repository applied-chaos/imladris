<?php

declare(strict_types=1);

namespace App\Observations;

/** The Relationship vocabulary: STIX names plus ours. The Relationships ticket adds the rest. */
enum RelationshipType: string
{
    case DuplicateOf = 'duplicate-of';
}
