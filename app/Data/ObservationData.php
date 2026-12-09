<?php

declare(strict_types=1);

namespace App\Data;

use App\Observations\ClockSkew\SkewLookup;
use App\Observations\ExtractionMethod;
use App\Observations\Observation;
use App\Observations\ObservationKind;
use App\Observations\ObservationVisibility;
use App\Ocsf\Vendor;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Observation: our envelope (time, citations, provenance, Entity links) around an OCSF event or an `other` summary.
 * `purged` is true once an Administrator Purged its content (ADR 0048); `summary`, `event` and `source_fields` are then null or empty. `content_withheld` is true, and `summary`, `event` and `source_fields` are null, when the caller may not read the bytes of a
 * Restricted Evidence Item it cites. `event` and `source_fields` are also null in list views (`detail` false). `retraction` is
 * set once the Observation has been retracted; the Observation is otherwise as submitted. Pass one `SkewLookup` for a whole list.
 */
#[TypeScript]
final class ObservationData extends Data
{
    /**
     * @param  array<string, mixed>|null  $event
     * @param  array<string, mixed>|null  $source_fields
     * @param  list<ObservationCitationData>  $evidence
     * @param  list<ObservationEntityData>  $entities
     */
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident_id,
        public string $incident_reference,
        public ObservationKind $kind,
        public ?int $class_uid,
        public ?string $class_name,
        public ?string $category_name,
        public bool $class_deprecated,
        public ?string $ocsf_version,
        public ?string $summary,
        public bool $content_withheld,
        public bool $purged,
        public ?array $event,
        public ?array $source_fields,
        public ObservationTimeData $time,
        #[DataCollectionOf(ObservationCitationData::class)]
        public array $evidence,
        public ExtractionMethod $method,
        public string $tool,
        public ?string $tool_version,
        public ?string $agent_run_id,
        public string $submitted_by,
        #[DataCollectionOf(ObservationEntityData::class)]
        public array $entities,
        public ?RetractionData $retraction,
    ) {}

    /** Relations `forViewing` reads: load them with `Observation::query()->with(self::RELATIONS)`. */
    public const array RELATIONS = ['incident', 'citations.item', 'links.entity.current', 'submitter', 'retraction.observation', 'retraction.replacement', 'retraction.retractor'];

    public static function forViewing(Observation $o, ObservationVisibility $visibility, bool $detail, SkewLookup $skew): self
    {
        $withheld = ! $visibility->mayReadContent($o);
        $class = $o->class_uid === null ? null : Vendor::class($o->class_uid);

        return new self(
            $o->id,
            $o->reference,
            $o->incident_id,
            $o->incident->reference,
            $o->kind,
            $o->class_uid,
            $class?->caption,
            $class?->categoryName,
            $class?->deprecated !== null,
            $o->ocsf_version,
            $withheld ? null : $o->summary,
            $withheld,
            $o->purged_at !== null,
            $detail && ! $withheld ? $o->eventTree() : null,
            $detail && ! $withheld ? $o->sourceTree() : null,
            ObservationTimeData::fromObservation($o, $skew->for($o)),
            array_values($o->citations->map(ObservationCitationData::fromCitation(...))->all()),
            $o->method,
            $o->tool,
            $o->tool_version,
            $o->agent_run_id,
            $o->submitter->username,
            array_values($o->links->map(ObservationEntityData::fromLink(...))->all()),
            $o->retraction === null ? null : RetractionData::fromRetraction($o->retraction),
        );
    }
}
