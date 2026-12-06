<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Recording Events through the API the way the Timeline tests need them. */
final class TimelineScene
{
    public const BASE = '/api/incidents/INC-0001';

    /**
     * Records an Event as the Analyst (or `$as`) and returns its code.
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function event(ObservationScene $s, array $attributes = [], ?Api $as = null): string
    {
        $code = ($as ?? $s->analyst)->post(self::BASE.'/events', ['title' => $attributes['description'] ?? 'Logon', 'description' => 'Logon', 'time' => '2026-11-28T02:25:48Z', ...$attributes])
            ->assertCreated()->json('code');
        assert(is_string($code));

        return $code;
    }

    /**
     * @param  list<string>  $evidence
     * @return TestResponse<Response>
     */
    public static function skew(ObservationScene $s, string $host, int $seconds, array $evidence = ['EV-001'], ?Api $as = null): TestResponse
    {
        return ($as ?? $s->analyst)->put(self::BASE."/hosts/{$host}/clock-skew", [
            'offset_seconds' => $seconds,
            'citations' => array_map(static fn (string $e): array => ['evidence' => $e], $evidence),
        ]);
    }
}
