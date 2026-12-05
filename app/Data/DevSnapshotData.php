<?php

declare(strict_types=1);

namespace App\Data;

use App\Dev\Snapshots\Snapshot;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One development database snapshot (local environment only). */
#[TypeScript]
final class DevSnapshotData extends Data
{
    public function __construct(
        public int $id,
        public string $label,
        public bool $pinned,
        public string $created_at,
        public int $tables,
        public int $rows,
    ) {}

    public static function fromSnapshot(Snapshot $snapshot): self
    {
        return new self($snapshot->id, $snapshot->label, $snapshot->pinned, $snapshot->createdAt->toIso8601String(), $snapshot->tables, $snapshot->rows);
    }
}
