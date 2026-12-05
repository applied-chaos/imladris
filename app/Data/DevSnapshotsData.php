<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Attributes\DataCollectionOf;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Dev snapshots page: newest first, with the outcome of the last action. */
#[TypeScript]
final class DevSnapshotsData extends Data
{
    /** @param  list<DevSnapshotData>  $snapshots */
    public function __construct(
        #[DataCollectionOf(DevSnapshotData::class)]
        public array $snapshots,
        public ?string $notice,
        public ?string $failure,
    ) {}
}
