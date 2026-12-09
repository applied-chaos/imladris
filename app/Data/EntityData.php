<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\Entity;
use App\Entities\EntityKind;
use App\Entities\EntityRevision;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An Entity as of one Revision: the current one, or the one in force at an `as_of` time. `revision_id` is what a change
 * names as `based_on` and what a link to this Entity should store.
 */
#[TypeScript]
final class EntityData extends Data
{
    /** @param list<EntityIdentifierData> $identifiers */
    public function __construct(
        public string $id,
        public string $reference,
        public EntityKind $kind,
        public string $name,
        public ?string $description,
        #[DataCollectionOf(EntityIdentifierData::class)]
        public array $identifiers,
        public string $revision_id,
        public int $revision_number,
        public string $recorded_at,
        public string $recorded_by,
        public ?string $reason,
        public string $created_at,
    ) {}

    /** The Revision must have its `author` loaded. */
    public static function fromRevision(Entity $entity, EntityRevision $revision): self
    {
        $payload = $revision->typed();

        return new self(
            $entity->id,
            $entity->reference,
            $payload->kind,
            $payload->name,
            $payload->description,
            array_map(EntityIdentifierData::fromIdentifier(...), $payload->identifiers),
            $revision->id,
            $revision->number,
            $revision->recorded_at->toIso8601String(),
            $revision->author->username,
            $revision->reason,
            $entity->created_at->toIso8601String(),
        );
    }

    /** The head's current Revision, which must be loaded with its author (`with('current.author')`). */
    public static function fromEntity(Entity $entity): self
    {
        $current = $entity->current;
        assert($current instanceof EntityRevision);

        return self::fromRevision($entity, $current);
    }
}
