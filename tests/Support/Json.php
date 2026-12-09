<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Typed reads of a JSON response, so Larastan can follow what tests assert on. */
final class Json
{
    /** @param TestResponse<Response> $response */
    public static function string(TestResponse $response, string $path): string
    {
        $value = $response->json($path);
        assert(is_string($value), "{$path} is not a string");

        return $value;
    }

    /** @param TestResponse<Response> $response */
    public static function int(TestResponse $response, string $path): int
    {
        $value = $response->json($path);
        assert(is_int($value), "{$path} is not an int");

        return $value;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<array<string, mixed>>
     */
    public static function rows(TestResponse $response, ?string $path = null): array
    {
        $rows = $response->json($path);
        assert(is_array($rows) && array_is_list($rows), 'not a list');

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    public static function column(TestResponse $response, string $field, ?string $path = null): array
    {
        return array_map(static fn (array $row): string => is_string($row[$field] ?? null) ? $row[$field] : '', self::rows($response, $path));
    }

    /**
     * @param  TestResponse<Response>  $response
     * @return array<string, mixed>
     */
    public static function row(TestResponse $response, string $path): array
    {
        $row = $response->json($path);
        assert(is_array($row));

        /** @var array<string, mixed> $row */
        return $row;
    }

    /** The `state` of an audit_log `before` or `after` JSON snapshot. */
    public static function state(mixed $snapshot): string
    {
        assert(is_string($snapshot));
        $decoded = json_decode($snapshot, true, 512, JSON_THROW_ON_ERROR);
        assert(is_array($decoded) && is_string($decoded['state'] ?? null));

        return $decoded['state'];
    }
}
