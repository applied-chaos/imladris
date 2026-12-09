<?php

declare(strict_types=1);

namespace App\Reviews;

use Carbon\CarbonImmutable;

/** One Retraction, Clock-skew Correction, refutation or Purge somewhere behind an Assertion, with when it happened. */
final readonly class SupportChange
{
    /**
     * @param  string  $reference  what changed: an Observation, an Assertion or the corrected source
     * @param  string|null  $via  the reference of the supporting Assertion it was reached through, null when the Revision cites it directly
     */
    public function __construct(public SupportChangeKind $kind, public CarbonImmutable $at, public string $reference, public ?string $via, public string $detail) {}
}
