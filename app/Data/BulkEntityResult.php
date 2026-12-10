<?php

declare(strict_types=1);

namespace App\Data;

use App\Entities\ImportStatus;
use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What happened to item `index` of a bulk import. `created` and `existing` carry the `entity`; `clash` carries the `matches`
 * that stopped it; `invalid` carries `errors` as `field => [messages]` for that item only.
 */
#[TypeScript]
final class BulkEntityResult extends Data
{
    /**
     * @param  list<EntityMatchData>  $matches
     * @param  array<string, list<string>>  $errors
     */
    public function __construct(
        public int $index,
        public ImportStatus $status,
        public ?EntityData $entity,
        #[DataCollectionOf(EntityMatchData::class)]
        public array $matches,
        public array $errors,
    ) {}
}
