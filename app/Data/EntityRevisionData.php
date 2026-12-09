<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\EntityKind;
use App\Entities\EntityRevision;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One Revision of an Entity: the full content at that point, who recorded it, in which Agent Run, and why. */
#[TypeScript]
final class EntityRevisionData extends Data
{
    /** @param list<EntityIdentifierData> $identifiers */
    public function __construct(
        public string $id,
        public int $number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $agent_run_id,
        public ?string $reason,
        public EntityKind $kind,
        public string $name,
        public ?string $description,
        #[DataCollectionOf(EntityIdentifierData::class)]
        public array $identifiers,
    ) {}

    /** The Revision must have its `author` loaded. */
    public static function fromRevision(EntityRevision $revision): self
    {
        $payload = $revision->typed();

        return new self(
            $revision->id,
            $revision->number,
            $revision->recorded_at->toIso8601String(),
            $revision->author->username,
            $revision->agent_run_id,
            $revision->reason,
            $payload->kind,
            $payload->name,
            $payload->description,
            array_map(EntityIdentifierData::fromIdentifier(...), $payload->identifiers),
        );
    }
}
