<?php

declare(strict_types=1);

namespace App\Exports;

use App\Evidence\Evidence;
use App\Evidence\EvidenceAccess;
use App\Incidents\Incident;
use App\Records\Markings;
use App\Records\Record;
use App\Records\Tlp;

/** The highest TLP an export may contain (ADR 0019). Records above it, and all Restricted Evidence, stay out. */
final readonly class ExportCeiling
{
    public function __construct(public Incident $incident, public Tlp $limit) {}

    public function admits(Record $record): bool
    {
        return Markings::tlp($record, $this->incident)->rank() <= $this->limit->rank();
    }

    public function admitsTlp(Tlp $tlp): bool
    {
        return $tlp->rank() <= $this->limit->rank();
    }

    /**
     * The Evidence that may be exported: within the ceiling and not Restricted, whoever asks.
     *
     * @param  list<string>  $ids
     * @return array<string, Evidence> by id
     */
    public function evidence(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $restricted = EvidenceAccess::named($ids);
        $out = [];
        foreach (Evidence::query()->where('incident_id', $this->incident->id)->whereIn('id', $ids)->get() as $item) {
            if (! isset($restricted[$item->id]) && $this->admits($item)) {
                $out[$item->id] = $item;
            }
        }

        return $out;
    }
}
