<?php

declare(strict_types=1);

namespace App\Purges;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;

/** Carries out a Purge (ADR 0048). Safe to run again after a crash, retry or duplicate dispatch: `Purges::run` finishes what is left. */
final class RunPurge implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    // Deleting every version of a multi-gigabyte object and every row of a large Incident takes a while.
    public int $timeout = 14_400;

    public function __construct(public readonly string $purgeId)
    {
        $this->onConnection('evidence')->onQueue('evidence');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new WithoutOverlapping($this->purgeId)->dontRelease()->expireAfter($this->timeout)];
    }

    public function handle(Purges $purges): void
    {
        $purges->run($this->purgeId);
    }
}
