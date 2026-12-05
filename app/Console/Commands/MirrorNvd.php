<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Models\Principal;
use App\Nvd\NvdMirrorRun;
use App\Nvd\NvdMirrorRunner;
use App\ReferenceData\ImportStatus;
use Illuminate\Console\Command;

final class MirrorNvd extends Command
{
    protected $signature = 'nvd:mirror
        {--file= : Directory holding the feeds (nvdcve-2.0-<name>.json.gz and .meta) instead of downloading them}
        {--only=all : all, modified or yearly}
        {--as= : Username recorded as Author of the item updates (default: the configured user or the oldest Admin)}
        {--force : Load feeds even when their .meta SHA-256 is unchanged}';

    protected $description = 'Load the NVD feeds into the local NVD Mirror and refresh Reference Data items that name their CVEs (ADR 0035)';

    public function handle(NvdMirrorRunner $runner): int
    {
        $only = (string) $this->option('only');
        if (! in_array($only, ['all', 'modified', 'yearly'], true)) {
            $this->error('--only must be all, modified or yearly');

            return self::FAILURE;
        }
        $as = $this->option('as');
        $author = is_string($as) && $as !== '' ? Principal::query()->where('username', $as)->first() : null;
        if (is_string($as) && $as !== '' && $author === null) {
            $this->error("No user {$as}");

            return self::FAILURE;
        }
        $file = $this->option('file');

        $running = NvdMirrorRun::inFlight();
        if ($running !== null && $running->status === ImportStatus::Running) {
            $this->error("A run is already in progress ({$running->id})");

            return self::FAILURE;
        }
        $run = $running ?? NvdMirrorRun::query()->create(['status' => ImportStatus::Queued, 'requested_by' => $author?->id]);
        $run = $runner->execute($run, $only, is_string($file) && $file !== '' ? $file : null, (bool) $this->option('force'));

        foreach ($run->progress as $feed => $state) {
            $this->line("{$feed}: {$state['state']} ({$state['cves']} CVEs)");
        }
        if ($run->status === ImportStatus::Failed) {
            $this->error((string) $run->message);

            return self::FAILURE;
        }
        $this->info((string) $run->message);

        return self::SUCCESS;
    }
}
