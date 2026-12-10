<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Purges\Purge;
use App\Purges\RunPurge;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;

#[Signature('purges:resume')]
#[Description('Queue again every Purge that has not finished and was requested over an hour ago')]
final class ResumePurges extends Command
{
    public function handle(): int
    {
        $queued = 0;
        Purge::query()->whereNull('completed_at')->where('requested_at', '<', Date::now()->subHour())->each(static function (Purge $purge) use (&$queued): void {
            RunPurge::dispatch($purge->id);
            $queued++;
        });
        $this->info("Queued {$queued} unfinished Purge(s).");

        return self::SUCCESS;
    }
}
