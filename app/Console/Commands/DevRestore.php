<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dev\Snapshots\DevSnapshots;
use App\Dev\Snapshots\SnapshotFailed;
use Illuminate\Console\Command;

final class DevRestore extends Command
{
    protected $signature = 'dev:restore {id : Snapshot id} {--force : Do not ask first}';

    protected $description = 'Restore the database to a snapshot (local environment only)';

    public function handle(DevSnapshots $snapshots): int
    {
        if (! DevSnapshots::enabled()) {
            $this->error('dev:restore only runs when APP_ENV is local.');

            return self::FAILURE;
        }

        try {
            $id = (int) $this->argument('id');
            $snapshot = $snapshots->find($id);
            if (! $this->option('force') && ! $this->confirm("Replace the whole database with snapshot {$id} ({$snapshot->label})?")) {
                return self::FAILURE;
            }
            $snapshots->restore($id);
            $this->info("Restored snapshot {$id}.");
        } catch (SnapshotFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
