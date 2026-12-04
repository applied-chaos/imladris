<?php

declare(strict_types=1);

namespace Tests\Support;

/** Import Bundle builders for tests. */
final class Bundles
{
    public const string IMPORTS = '/api/incidents/INC-0001/imports';

    /**
     * @param  list<array<string, mixed>>  $records
     * @return array<string, mixed>
     */
    public static function make(array $records, string $source = 'EDR export', string $version = '2.0'): array
    {
        return ['bundle_version' => $version, 'source' => $source, 'records' => $records];
    }

    /** @return array<string, mixed> */
    public static function host(string $id, string $name, array $extra = []): array
    {
        return ['type' => 'observation', 'id' => $id, 'data' => ['kind' => 'host', 'name' => $name], ...$extra];
    }

    /** @return array<string, mixed> */
    public static function ip(string $id, string $address, array $extra = []): array
    {
        return ['type' => 'observation', 'id' => $id, 'data' => ['kind' => 'ip_address', 'address' => $address], ...$extra];
    }
}
