<?php

declare(strict_types=1);

namespace App\Dev\Snapshots;

use Carbon\CarbonImmutable;

final readonly class Snapshot
{
    public function __construct(
        public int $id,
        public string $label,
        public bool $pinned,
        public CarbonImmutable $createdAt,
        public string $migrations,
        public int $tables,
        public int $rows,
    ) {}
}
