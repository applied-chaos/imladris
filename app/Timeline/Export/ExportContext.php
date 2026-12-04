<?php

declare(strict_types=1);

namespace App\Timeline\Export;

use App\Data\EventData;
use App\Data\TimelineColumnData;
use App\Records\Tlp;
use Carbon\CarbonImmutable;

/**
 * Everything a renderer needs. `omitted` counts the records left out above the ceiling or as Restricted Evidence (ADR 0019).
 */
final readonly class ExportContext
{
    /**
     * @param  array<string, mixed>  $filter
     * @param  list<TimelineColumnData>  $columns
     * @param  list<EventData>  $events
     * @param  array<string, list<CitedEvidence>>  $citations  by Event code
     */
    public function __construct(
        public string $incidentCode,
        public string $incidentTitle,
        public CarbonImmutable $generatedAt,
        public string $generatedBy,
        public string $filterText,
        public array $filter,
        public ExportOptions $options,
        public array $columns,
        public int $total,
        public array $events,
        public array $citations,
        public ?Tlp $ceiling = null,
        public int $omitted = 0,
    ) {}
}
