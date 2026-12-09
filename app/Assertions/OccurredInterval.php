<?php

declare(strict_types=1);

namespace App\Assertions;

use Carbon\CarbonImmutable;

/** When the claimed thing happened (ADR 0046): an interval in UTC whose bounds may each be unknown (null), never filled with another time. */
final readonly class OccurredInterval
{
    public function __construct(public ?CarbonImmutable $earliest = null, public ?CarbonImmutable $latest = null) {}

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $parse = static fn (mixed $value): ?CarbonImmutable => is_string($value) ? new CarbonImmutable($value, 'UTC') : null;

        return new self($parse($data['earliest'] ?? null), $parse($data['latest'] ?? null));
    }

    /** @return array{earliest: string|null, latest: string|null} */
    public function toArray(): array
    {
        $format = static fn (?CarbonImmutable $t): ?string => $t?->utc()->format('Y-m-d\TH:i:s.u\Z');

        return ['earliest' => $format($this->earliest), 'latest' => $format($this->latest)];
    }
}
