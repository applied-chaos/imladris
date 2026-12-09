<?php

declare(strict_types=1);

namespace App\Evidence;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/** Hashes a staged Evidence Item's bytes and stores them (ADR 0042). Safe to run again after a crash, retry or duplicate dispatch. */
final class VerifyEvidence implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    // A multi-gigabyte image is streamed and hashed here, far past the default worker timeout.
    public int $timeout = 14_400;

    public function __construct(public readonly string $itemId)
    {
        $this->onConnection('evidence')->onQueue('evidence');
    }

    /** @return list<object> */
    public function middleware(): array
    {
        return [new WithoutOverlapping($this->itemId)->releaseAfter(30)->expireAfter($this->timeout)];
    }

    public function handle(Verification $verification): void
    {
        $verification->run($this->itemId);
    }

    public function failed(Throwable $exception): void
    {
        app(Verification::class)->giveUp($this->itemId, $exception->getMessage());
    }
}
