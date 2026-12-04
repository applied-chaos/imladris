<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Import Bundle builders and helpers for tests. */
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

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function host(string $id, string $name, array $extra = []): array
    {
        return ['type' => 'observation', 'id' => $id, 'data' => ['kind' => 'host', 'name' => $name], ...$extra];
    }

    /**
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    public static function ip(string $id, string $address, array $extra = []): array
    {
        return ['type' => 'observation', 'id' => $id, 'data' => ['kind' => 'ip_address', 'address' => $address], ...$extra];
    }

    /**
     * Posts a bundle as JSON.
     *
     * @param  array<string, mixed>  $bundle
     * @return TestResponse<Response>
     */
    public static function push(Api $as, array $bundle): TestResponse
    {
        return $as->postRaw(self::IMPORTS, json_encode($bundle, JSON_THROW_ON_ERROR));
    }

    /**
     * The problems of a refused bundle, as one string.
     *
     * @param  TestResponse<Response>  $response
     */
    public static function problems(TestResponse $response): string
    {
        $problems = $response->json('errors.bundle');

        return is_array($problems) ? implode(' ', array_map(static fn (mixed $p): string => is_string($p) ? $p : '', $problems)) : '';
    }

    /** The id of the first Import row, for running its queued job. */
    public static function firstImportId(): string
    {
        $id = DB::table('imports')->orderBy('code')->value('id');
        assert(is_string($id));

        return $id;
    }
}
