<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Evidence\Evidence;
use App\Evidence\VerifyContent;
use App\Models\Principal;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Re-hashes a large item on request; the outcome lands in its Chain of Custody. */
final class RecheckEvidence implements ShouldQueue
{
    use Queueable;

    public int $timeout = 3600;

    public function __construct(public readonly string $evidenceId, public readonly string $requestedById) {}

    public function handle(VerifyContent $verify): void
    {
        $verify->recheck(Evidence::query()->findOrFail($this->evidenceId), Principal::query()->findOrFail($this->requestedById));
    }
}
