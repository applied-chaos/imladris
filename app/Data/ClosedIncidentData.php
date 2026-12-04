<?php

declare(strict_types=1);

namespace App\Data;

use App\Retention\PurgeState;
use App\Retention\RetentionYears;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** A closed (or purged) Incident as the retention console lists it: metadata only. `version` is the live period's, null once purged. */
#[TypeScript]
final class ClosedIncidentData extends Data
{
    public function __construct(
        public string $code,
        public string $title,
        public string $closed_at,
        public string $set_by,
        public RetentionYears $years,
        public string $expires_at,
        public PurgeState $purge,
        public ?int $version,
    ) {}
}
