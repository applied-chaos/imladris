<?php

declare(strict_types=1);

namespace App\Observations\Merge;

use App\Citations\NewCitation;
use App\Incidents\Incident;
use App\Models\Principal;
use App\Observations\Observation;

/** Everything a MergeParticipant needs to know about one Merge. */
final readonly class MergePair
{
    /** @param list<NewCitation> $citations */
    public function __construct(
        public Incident $incident,
        public Observation $absorbed,
        public Observation $survivor,
        public Principal $author,
        public ObservationMerger $merger,
        public array $citations = [],
    ) {}
}
