<?php

declare(strict_types=1);

namespace App\Data;

use App\Retention\RetentionPeriod;
use App\Retention\RetentionYears;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** The Retention Period of a closed Incident. */
#[TypeScript]
final class RetentionData extends Data
{
    /** @param  string  $set_by  the Lead who closed the Incident */
    public function __construct(public RetentionYears $years, public string $closed_at, public string $expires_at, public string $set_by, public int $version) {}

    public static function of(RetentionPeriod $p): self
    {
        return new self($p->years, $p->closed_at->toIso8601ZuluString(), $p->expires_at->toIso8601ZuluString(), $p->author->username, $p->version);
    }
}
