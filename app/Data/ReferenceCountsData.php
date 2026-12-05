<?php

declare(strict_types=1);

namespace App\Data;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReferenceCountsData extends Data
{
    public function __construct(public int $threat_actor, public int $intrusion_set, public int $attack_pattern, public int $vulnerability, public int $malware, public int $tool) {}
}
