<?php

declare(strict_types=1);

namespace App\Data;

use App\Health\CheckStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class HealthReport extends Data
{
    public function __construct(
        public CheckStatus $status,
        public HealthChecks $checks,
    ) {}

    public static function fromChecks(CheckStatus $database, CheckStatus $valkey, CheckStatus $queue): self
    {
        $healthy = $database === CheckStatus::Ok && $valkey === CheckStatus::Ok && $queue === CheckStatus::Ok;

        return new self(
            $healthy ? CheckStatus::Ok : CheckStatus::Failing,
            new HealthChecks($database, $valkey, $queue),
        );
    }
}
