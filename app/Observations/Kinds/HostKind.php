<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\InfrastructureType;
use Carbon\CarbonImmutable;

final class HostKind extends KindDefinition
{
    private const string MAC = '/^(?:[0-9a-f]{2}([:-]))(?:[0-9a-f]{2}\\1){4}[0-9a-f]{2}$|^[0-9a-f]{12}$|^(?:[0-9a-f]{4}\\.){2}[0-9a-f]{4}$/i';

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'os' => ['nullable', 'string', 'max:255'],
            'host_type' => ['nullable', 'in:physical,virtual,container,cloud'],
            'first_seen' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'last_seen' => ['nullable', 'date', 'regex:'.self::OFFSET],
            'mac_addresses' => ['nullable', 'array'],
            'mac_addresses.*' => ['string', 'regex:'.self::MAC],
            ...InfrastructureType::rules(),
        ];
    }

    public function normalise(array $valid): array
    {
        return [
            'name' => self::text($valid['name'] ?? null),
            'os' => self::text($valid['os'] ?? null),
            'host_type' => self::optionalText($valid['host_type'] ?? null),
            'first_seen' => self::seen($valid['first_seen'] ?? null),
            'last_seen' => self::seen($valid['last_seen'] ?? null),
            'mac_addresses' => self::macs($valid['mac_addresses'] ?? null),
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

    private static function seen(mixed $value): ?string
    {
        return is_string($value) ? CarbonImmutable::parse($value)->utc()->toIso8601String() : null;
    }

    /**
     * @return list<string>
     */
    private static function macs(mixed $value): array
    {
        return array_values(array_unique(array_map(
            static fn (string $mac): string => implode(':', str_split(strtolower(str_replace([':', '-', '.'], '', $mac)), 2)),
            self::strings($value),
        )));
    }
}
