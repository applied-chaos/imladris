<?php

declare(strict_types=1);

namespace App\Data;

use App\Evidence\EvidenceItem;
use App\Evidence\EvidenceState;
use App\OpenApi\StringList;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\LiteralTypeScriptType;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Evidence Item: provenance and the claim as registered, and, once verified, the stored bytes. `stored_sha256` and
 * `stored_size` are null until `state` is `stored`; on `failed` the `found_*` fields hold what the bytes really were.
 * `shared_with` lists the other Items on this Incident that share the same bytes.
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
        public string $original_path,
        public string $collector,
        public string $acquired_at,
        public string $claimed_sha256,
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
    ) {}

    /** The Item with its relations loaded and the other Items on its Incident that share its bytes. */
    public static function forViewing(EvidenceItem $item): self
    {
        $shared = $item->evidence_object_id === null ? [] : array_values(array_map(
            static fn (EvidenceItem $other): string => $other->reference,
            EvidenceItem::query()
                ->where('incident_id', $item->incident_id)
                ->where('evidence_object_id', $item->evidence_object_id)
                ->whereKeyNot($item->id)
                ->orderBy('reference_number')
                ->get()
                ->all(),
        ));

        return self::fromItem($item->loadMissing(['incident', 'registrar', 'object']), $shared);
    }

    /** @param list<string> $sharedWith */
    public static function fromItem(EvidenceItem $item, array $sharedWith = []): self
    {
        $stored = $item->object;

        return new self(
            $item->id,
            $item->reference,
            $item->incident_id,
            $item->incident->reference,
            $item->source,
            $item->original_path,
            $item->collector,
            $item->acquired_at->toIso8601String(),
            $item->claimed_sha256,
            $item->claimed_size,
            $item->source_uri,
            $item->state,
            $item->failure,
            $item->actual_sha256,
            $item->actual_size,
            $stored?->sha256,
            $stored?->size,
            $item->verified_at?->toIso8601String(),
            $item->registrar->username,
            $item->created_at->toIso8601String(),
            $sharedWith,
        );
    }
}
