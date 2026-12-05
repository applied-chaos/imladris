<?php

declare(strict_types=1);

namespace App\Nvd;

use App\ReferenceData\ImportStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Runs a queued Mirror refresh. Re-running a finished run does nothing; an interrupted one starts over and converges. */
final class RunNvdMirror implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 7200;

    public function __construct(public readonly string $runId) {}

    public function handle(NvdMirrorRunner $runner): void
    {
        $run = NvdMirrorRun::query()->find($this->runId);
        if ($run === null || $run->status->finished()) {
            return;
        }
        $runner->execute($run);
    }

    public function failed(\Throwable $exception): void
    {
        NvdMirrorRun::query()->whereKey($this->runId)->whereIn('status', [ImportStatus::Queued, ImportStatus::Running])
            ->update(['status' => ImportStatus::Failed, 'finished_at' => now(), 'message' => 'The refresh stopped unexpectedly; run it again.']);
    }
}
