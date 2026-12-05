<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Dev\Snapshots\DevSnapshots;
use App\Dev\Snapshots\SnapshotFailed;
use Illuminate\Console\Command;

final class DevSnapshotDelete extends Command
{
    protected $signature = 'dev:snapshot:delete {id : Snapshot id}';

    protected $description = 'Delete a database snapshot (local environment only)';

    public function handle(DevSnapshots $snapshots): int
    {
        if (! DevSnapshots::enabled()) {
            $this->error('dev:snapshot:delete only runs when APP_ENV is local.');

            return self::FAILURE;
        }

        try {
            $snapshots->delete((int) $this->argument('id'));
            $this->info('Snapshot deleted.');
        } catch (SnapshotFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
