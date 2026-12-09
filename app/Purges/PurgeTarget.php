<?php

declare(strict_types=1);

namespace App\Purges;

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Incidents\Incident;
use App\Observations\Observation;
use App\References\Reference;

/** The record a Purge names, found by its display reference (`EVD-90`, `OBS-900`, `INC-3`) and no other way. */
final readonly class PurgeTarget
{
    private function __construct(public PurgeSubject $subject, public string $id, public string $reference, public string $incidentReference) {}

    public static function find(string $value): ?self
    {
        $reference = Reference::parse($value);
        $subject = $reference === null ? null : PurgeSubject::forReference($reference->type);
        if ($reference === null || $subject === null) {
            return null;
        }
        $number = $reference->number;

        return match ($subject) {
            PurgeSubject::Incident => ($incident = Incident::query()->where('reference_number', $number)->first()) === null
                ? null : new self($subject, $incident->id, $incident->reference, $incident->reference),
            PurgeSubject::EvidenceItem => ($item = EvidenceItem::query()->with('incident')->where('reference_number', $number)->first()) === null
                ? null : new self($subject, $item->id, $item->reference, $item->incident->reference),
            PurgeSubject::Observation => ($observation = Observation::query()->with('incident')->where('reference_number', $number)->first()) === null
                ? null : new self($subject, $observation->id, $observation->reference, $observation->incident->reference),
        };
    }

    /** An Incident target with a sub-incident that is not purged yet. */
    public function hasUnpurgedSubIncidents(): bool
    {
        return $this->subject === PurgeSubject::Incident
            && Incident::query()->where('parent_id', $this->id)->whereNull('purged_at')->exists();
    }

    /** An Evidence Item target still being verified. */
    public function isBeingVerified(): bool
    {
        return $this->subject === PurgeSubject::EvidenceItem
            && EvidenceItem::query()->whereKey($this->id)->where('state', EvidenceState::Verifying->value)->exists();
    }
}
