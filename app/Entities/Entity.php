<?php

declare(strict_types=1);

namespace App\Entities;

use App\References\ReferenceType;
use App\Revisions\RevisedRecord;
use App\Revisions\Revision;
use Illuminate\Support\Facades\DB;

/**
 * A server, application, account or other thing the investigation talks about (ADR 0047). Content lives in `EntityRevision`s;
 * `entity_identifiers` is the flattened copy of the current Revision's identifiers that `Entities` queries and constrains.
 *
 * @property string|null $merged_into the Entity this one was merged into (one hop, derived from the current Revision)
 *
 * @extends RevisedRecord<EntityRevision>
 */
final class Entity extends RevisedRecord
{
    protected $table = 'entities';

    public static function referenceType(): ReferenceType
    {
        return ReferenceType::Entity;
    }

    public static function revisionClass(): string
    {
        return EntityRevision::class;
    }

    /** @param EntityRevision $revision */
    public function revisionAppended(Revision $revision): void
    {
        $payload = $revision->typed();

        $this->forceFill(['merged_into' => $payload->mergedInto])->save();
        DB::table('entity_identifiers')->where('entity_id', $this->id)->delete();
        DB::table('entity_identifiers')->insert(array_map(fn (EntityIdentifier $identifier): array => [
            'entity_id' => $this->id,
            'namespace' => $identifier->namespace->value,
            'value' => $identifier->value,
            'valid_from' => $identifier->validFrom,
            'valid_to' => $identifier->validTo,
            'source' => $identifier->source,
        ], $payload->identifiers));
    }

    /**
     * This Entity's id and those of the Entities merged into it (ADR 0047), the ids that mean this Entity.
     *
     * @return list<string>
     */
    public function mergedIds(): array
    {
        $merged = self::query()->where('merged_into', $this->id)->get(['id'])->map(static fn (self $entity): string => $entity->id)->all();

        return [$this->id, ...$merged];
    }
}
