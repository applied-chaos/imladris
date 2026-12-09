<?php

declare(strict_types=1);

namespace App\Observations;

use Carbon\CarbonImmutable;

/** The time of an Observation as ADR 0046 keeps it: an interval (a null bound is unknown), the original text and the other clocks. */
final readonly class OccurredTime
{
    public function __construct(
        public ?CarbonImmutable $earliest = null,
        public ?CarbonImmutable $latest = null,
        public ?string $sourceTimestamp = null,
        public ?string $sourceTimezone = null,
        public ?bool $timezoneAssumed = null,
        public ?CarbonImmutable $recordedAt = null,
        public ?CarbonImmutable $discoveredAt = null,
    ) {}

    /** @return array<string, string|bool|null> */
    public function canonical(): array
    {
        $format = static fn (?CarbonImmutable $t): ?string => $t?->utc()->format('Y-m-d\TH:i:s.u\Z');

        return [
            'earliest' => $format($this->earliest),
            'latest' => $format($this->latest),
            'source_timestamp' => $this->sourceTimestamp,
            'source_timezone' => $this->sourceTimezone,
            'timezone_assumed' => $this->timezoneAssumed,
            'recorded_at' => $format($this->recordedAt),
            'discovered_at' => $format($this->discoveredAt),
        ];
    }
}
