<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\InfrastructureType;
use Carbon\CarbonImmutable;

final class HostKind extends KindDefinition
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'os' => ['nullable', 'string', 'max:255'],
            'host_type' => ['nullable', 'in:physical,virtual,container,cloud'],
            'first_seen' => ['nullable', 'date', 'regex:/(Z|[+-]\d{2}:?\d{2})$/'],
            'last_seen' => ['nullable', 'date', 'regex:/(Z|[+-]\d{2}:?\d{2})$/'],
            ...InfrastructureType::rules(),
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'name' => self::text($valid['name'] ?? null),
            'os' => self::text($valid['os'] ?? null),
            'host_type' => self::optionalText($valid['host_type'] ?? null),
            'first_seen' => self::instant($valid['first_seen'] ?? null),
            'last_seen' => self::instant($valid['last_seen'] ?? null),
            ...InfrastructureType::normalise($valid),
        ];
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        return mb_strtolower(self::text($details['name'] ?? null));
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        return self::text($details['name'] ?? null);
    }

    private static function instant(mixed $value): ?string
    {
        return is_string($value) ? CarbonImmutable::parse($value)->utc()->toIso8601String() : null;
    }
}
