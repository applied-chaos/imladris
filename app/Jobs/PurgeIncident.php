<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Principal;
use App\Retention\Purges;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Purges an expired closed Incident (ADR 0010). Safe to run again: it finishes whatever a crash left undone. */
final class PurgeIncident implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly string $code, public readonly string $adminId) {}

    public function handle(Purges $purges): void
    {
        $purges->run($this->code, Principal::query()->findOrFail($this->adminId));
    }
}
