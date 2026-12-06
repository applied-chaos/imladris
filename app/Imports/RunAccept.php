<?php

declare(strict_types=1);

namespace App\Imports;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/** Accepts a large Import's proposed claims on a worker. Safe to run twice: a finished run is left alone, and accepting is repeatable. */
final class RunAccept implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public readonly string $runId)
    {
        $this->onQueue(RunImport::QUEUE);
        $this->timeout = config()->integer('imports.job_timeout');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [(new WithoutOverlapping($this->runId))->dontRelease()->expireAfter($this->timeout + 60)];
    }

    public function handle(AcceptRuns $runs): void
    {
        $run = ImportAcceptRun::query()->find($this->runId);
        if ($run === null || $run->status->finished()) {
            return;
        }
        $runs->execute($run);
    }

    public function failed(Throwable $exception): void
    {
        $run = ImportAcceptRun::query()->find($this->runId);
        $done = $run === null ? 0 : $run->done;
        app(AcceptRuns::class)->fail($this->runId, RunImport::reason($exception, $this->timeout)." ({$done} claims were accepted before it stopped; accept again to continue)");
    }
}
