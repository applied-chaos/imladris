<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dev\Snapshots\DevSnapshots;
use App\Dev\Snapshots\SnapshotFailed;
use Illuminate\Console\Command;

final class DevSnapshotList extends Command
{
    protected $signature = 'dev:snapshot:list';

    protected $description = 'List database snapshots (local environment only)';

    public function handle(DevSnapshots $snapshots): int
    {
        if (! DevSnapshots::enabled()) {
            $this->error('dev:snapshot:list only runs when APP_ENV is local.');

            return self::FAILURE;
        }

        try {
            $this->table(['Id', 'Label', 'Pinned', 'Taken', 'Tables', 'Rows'], array_map(
                static fn ($s): array => [$s->id, $s->label, $s->pinned ? 'yes' : 'no', $s->createdAt->toDateTimeString(), $s->tables, $s->rows],
                $snapshots->list(),
            ));
        } catch (SnapshotFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
