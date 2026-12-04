<?php

declare(strict_types=1);

namespace App\Data;

use App\Health\CheckStatus;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class HealthChecks extends Data
{
    public function __construct(
        public CheckStatus $database,
        public CheckStatus $valkey,
        public CheckStatus $queue,
    ) {}
}
