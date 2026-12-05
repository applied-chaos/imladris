<?php

declare(strict_types=1);

namespace App\Observations\Kinds;

use App\Observations\Kind;
use Illuminate\Validation\ValidationException;

final class RegistryKeyKind extends KindDefinition
{
    private const array HIVES = [
        'HKLM' => 'HKEY_LOCAL_MACHINE',
        'HKEY_LOCAL_MACHINE' => 'HKEY_LOCAL_MACHINE',
        'HKCU' => 'HKEY_CURRENT_USER',
        'HKEY_CURRENT_USER' => 'HKEY_CURRENT_USER',
        'HKU' => 'HKEY_USERS',
        'HKEY_USERS' => 'HKEY_USERS',
        'HKCR' => 'HKEY_CLASSES_ROOT',
        'HKEY_CLASSES_ROOT' => 'HKEY_CLASSES_ROOT',
        'HKCC' => 'HKEY_CURRENT_CONFIG',
        'HKEY_CURRENT_CONFIG' => 'HKEY_CURRENT_CONFIG',
    ];

    private const string DATA_TYPES = 'REG_NONE,REG_SZ,REG_EXPAND_SZ,REG_BINARY,REG_DWORD,REG_DWORD_BIG_ENDIAN,REG_LINK,REG_MULTI_SZ,REG_RESOURCE_LIST,REG_FULL_RESOURCE_DESCRIPTION,REG_RESOURCE_REQUIREMENTS_LIST,REG_QWORD';

    public function rules(): array
    {
        return [
            'host' => ['required', 'string', 'regex:/^[A-Z]{2}-\d+$/'],
            'key' => ['required', 'string', 'max:2000'],
            'value_name' => ['nullable', 'string', 'max:1000'],
            'value_data' => ['nullable', 'string', 'max:65535'],
            'data_type' => ['nullable', 'in:'.self::DATA_TYPES],
            'modified_time' => ['nullable', 'date', 'regex:'.self::OFFSET],
        ];
    }

    public function references(): array
    {
        return ['host' => ReferenceField::to(Kind::Host)];
    }

    public function normalise(array $valid): array
    {
        return [
            'key' => self::canonicalKey(self::text($valid['key'] ?? null)),
            'value_name' => self::text($valid['value_name'] ?? null),
            'value_data' => self::optionalText($valid['value_data'] ?? null),
            'data_type' => self::optionalText($valid['data_type'] ?? null),
            'modified_time' => self::instant($valid['modified_time'] ?? null),
        ];
    }

    public function check(array $details, array $refs): void
    {
        $hive = explode('\\', self::text($details['key'] ?? null))[0];
        if (! in_array($hive, self::HIVES, true)) {
            throw ValidationException::withMessages(['key' => ['A registry key starts with a hive such as HKEY_LOCAL_MACHINE, HKLM or \REGISTRY\MACHINE.']]);
        }
    }

    public function key(array $details, ?string $hostId, ?string $targetId): string
    {
        $key = mb_strtolower(self::text($details['key'] ?? null));
        $value = mb_strtolower(self::text($details['value_name'] ?? null));

        $natural = "{$hostId}|{$key}|{$value}";

        return mb_strlen($natural) <= 255 ? $natural : "{$hostId}|sha256:".hash('sha256', "{$key}|{$value}");
    }

    public function display(array $details, ?string $hostCode, ?string $targetCode): string
    {
        $key = self::text($details['key'] ?? null);
        $value = self::text($details['value_name'] ?? null);

        $name = $value === '' ? $key : "{$key}\\{$value}";

        return mb_strlen($name) <= 255 ? $name : '…'.mb_substr($name, -254);
    }

    private static function canonicalKey(string $key): string
    {
        $parts = array_values(array_filter(explode('\\', $key), static fn (string $part): bool => $part !== ''));
        if ($parts !== [] && strtoupper($parts[0]) === 'REGISTRY' && isset($parts[1]) && in_array(strtoupper($parts[1]), ['MACHINE', 'USER'], true)) {
            $parts = [strtoupper($parts[1]) === 'MACHINE' ? 'HKLM' : 'HKU', ...array_slice($parts, 2)];
        }
        if ($parts !== [] && isset(self::HIVES[strtoupper($parts[0])])) {
            $parts[0] = self::HIVES[strtoupper($parts[0])];
        }

        return implode('\\', $parts);
    }
}
