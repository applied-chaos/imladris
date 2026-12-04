<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Evidence\VerifyContent;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Hashes a completed direct-to-S3 upload, then registers the Evidence or marks it failed (ADR 0015, 0017). */
final class SettleEvidenceUpload implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 3600;

    public function __construct(public readonly string $evidenceId) {}

    public function handle(VerifyContent $verify): void
    {
        $verify->settle($this->evidenceId);
    }
}
