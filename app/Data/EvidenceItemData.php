<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\Evidence\EvidenceVisibility;
use App\Evidence\Sensitivity;
use App\OpenApi\StringList;
use App\Timeline\Track;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Evidence Item: provenance and claim as registered and, once verified, the stored bytes (`stored_*` are null until `state` is `stored`; on `failed` the `found_*` fields hold what the bytes were).
 * `derived_from` is null for an original or an unseen source; `content_readable` says whether the viewer may open ranges now.
 * `metadata_withheld` is true on a Restricted Item to a viewer without `evidence.read_restricted`: its path, collector, source URI and digests are then null.
 */
#[TypeScript]
final class EvidenceItemData extends Data
{
    /** @param list<string> $shared_with */
    public function __construct(
        public string $id,
        public string $reference,
        public string $incident_id,
        public string $incident_reference,
        public string $source,
        public ?string $original_path,
        public ?string $collector,
        public string $acquired_at,
        public ?string $claimed_sha256,
        public int $claimed_size,
        public ?string $source_uri,
        public EvidenceState $state,
        public ?string $failure,
        public ?string $found_sha256,
        public ?int $found_size,
        public ?string $stored_sha256,
        public ?int $stored_size,
        public ?string $verified_at,
        public string $registered_by,
        public string $registered_at,
        #[StringList, LiteralTypeScriptType('string[]')]
        public array $shared_with,
        public Sensitivity $sensitivity,
        public ?string $derived_from,
        public bool $content_readable,
        public ?string $agent_run_id,
        public bool $metadata_withheld,
        public ?Track $default_track,
    ) {}

    /** The Item with its relations loaded and the other Items on its Incident that share its bytes. */
    public static function forViewing(EvidenceItem $item, EvidenceVisibility $visibility): self
    {
        $shared = $item->evidence_object_id === null ? [] : array_values(array_map(
            static fn (EvidenceItem $other): string => $other->reference,
            $visibility->scope(EvidenceItem::query())
                ->where('incident_id', $item->incident_id)
                ->where('evidence_object_id', $item->evidence_object_id)
                ->whereKeyNot($item->id)
                ->orderBy('reference_number')
                ->get()
                ->all(),
        ));

        $item->loadMissing(['incident', 'registrar', 'object', 'derivedFrom']);
        $source = $item->derivedFrom;

        return self::fromItem(
            $item,
            $shared,
            $source !== null && $visibility->canSee($source) ? $source->reference : null,
            $item->state === EvidenceState::Stored && $visibility->canReadBytes($item),
            $visibility->canReadMetadata($item),
        );
    }

    /** @param list<string> $sharedWith */
    public static function fromItem(EvidenceItem $item, array $sharedWith, ?string $derivedFrom, bool $contentReadable, bool $metadataVisible): self
    {
        $stored = $item->object;

        return new self(
            $item->id,
            $item->reference,
            $item->incident_id,
            $item->incident->reference,
            $item->source,
            $metadataVisible ? $item->original_path : null,
            $metadataVisible ? $item->collector : null,
            $item->acquired_at->toIso8601String(),
            $metadataVisible ? $item->claimed_sha256 : null,
            $item->claimed_size,
            $metadataVisible ? $item->source_uri : null,
            $item->state,
            $item->failure,
            $metadataVisible ? $item->actual_sha256 : null,
            $item->actual_size,
            $metadataVisible ? $stored?->sha256 : null,
            $stored?->size,
            $item->verified_at?->toIso8601String(),
            $item->registrar->username,
            $item->created_at->toIso8601String(),
            $sharedWith,
            $item->sensitivity,
            $derivedFrom,
            $contentReadable,
            $item->agent_run_id,
            ! $metadataVisible,
            $item->default_track,
        );
    }
}
