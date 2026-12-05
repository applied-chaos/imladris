<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dev\Snapshots\DevSnapshots;
use App\Dev\Snapshots\SnapshotFailed;
use Illuminate\Console\Command;

final class DevSnapshot extends Command
{
    protected $signature = 'dev:snapshot {label? : Name for the snapshot} {--pin : Keep it when older ones are pruned}';

    protected $description = 'Copy the whole database into a snapshot (local environment only)';

    public function handle(DevSnapshots $snapshots): int
    {
        if (! DevSnapshots::enabled()) {
            $this->error('dev:snapshot only runs when APP_ENV is local.');

            return self::FAILURE;
        }

        try {
            $snapshot = $snapshots->take(is_string($label = $this->argument('label')) ? $label : 'manual', (bool) $this->option('pin'));
            $this->info("Snapshot {$snapshot->id} taken ({$snapshot->tables} tables, {$snapshot->rows} rows).");
        } catch (SnapshotFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
