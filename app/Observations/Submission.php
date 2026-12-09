<?php

declare(strict_types=1);

namespace App\Observations;

use App\Incidents\Incident;
use App\Ocsf\OcsfIssue;
use App\Timeline\Track;

/**
 * One parsed, validated Observation, ready to store. `event` and `sourceFields` are canonical JSON text. Build it with
 * `ObservationParser`; the Observation's identity is its `fingerprint()`, which ignores who sent it, with which tool and key.
 */
final readonly class Submission
{
    /**
     * @param  list<EvidenceCitation>  $evidence
     * @param  list<EntityLink>  $entities
     * @param  list<OcsfIssue>  $warnings
     */
    public function __construct(
        public Incident $incident,
        public ObservationKind $kind,
        public ?int $classUid,
        public ?string $summary,
        public ?string $event,
        public string $sourceFields,
        public OccurredTime $time,
        public array $evidence,
        public ExtractionMethod $method,
        public string $tool,
        public ?string $toolVersion,
        public array $entities,
        public array $warnings,
        public ?Track $track = null,
    ) {}

    /** What the source said and where and when, so re-sending the same content under any key finds the Observation already there. */
    public function fingerprint(): string
    {
        $citations = array_map(static fn (EvidenceCitation $c): string => $c->item->id.'|'.$c->reference, $this->evidence);
        sort($citations);

        return hash('sha256', Canonical::encode([
            'incident' => $this->incident->id,
            'kind' => $this->kind->value,
            'class_uid' => $this->classUid,
            'summary' => $this->summary,
            'event' => $this->event === null ? null : json_decode($this->event),
            'source_fields' => json_decode($this->sourceFields),
            'time' => $this->time->canonical(),
            'evidence' => $citations,
        ]));
    }
}
