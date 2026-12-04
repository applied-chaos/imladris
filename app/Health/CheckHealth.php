<?php

declare(strict_types=1);

namespace App\Health;

use App\Data\HealthReport;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Throwable;

final class CheckHealth
{
    public function __invoke(): HealthReport
    {
        return HealthReport::fromChecks(
            database: $this->probe(static fn () => DB::select('select 1')),
            valkey: $this->probe(static fn () => Redis::connection()->ping()),
            queue: $this->probe(static fn () => Queue::size()),
        );
    }

    /** @param Closure(): mixed $check */
    private function probe(Closure $check): CheckStatus
    {
        try {
            $check();

            return CheckStatus::Ok;
        } catch (Throwable) {
            return CheckStatus::Failing;
        }
    }
}
