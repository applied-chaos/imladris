<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Incidents\Incident;
use App\Models\Principal;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Fixtures for tests of search: records carrying a known word, and the references a response lists. */
final class Searched
{
    /** @param array<array-key, mixed> $query */
    public static function path(array $query): string
    {
        return '/api/v1/search?'.http_build_query($query);
    }

    /**
     * References in the order a response lists them.
     *
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    public static function references(TestResponse $response): array
    {
        return Json::column($response, 'reference', 'data');
    }

    /**
     * An Observation whose summary says `$summary`, citing a new Evidence Item (`$evidence` overrides its registration).
     *
     * @param  array<string, mixed>  $overrides
     * @param  array<string, mixed>  $evidence
     */
    public static function observation(Incident $incident, Principal $by, string $summary, array $overrides = [], array $evidence = []): string
    {
        $item = Observed::evidence($incident, by: $by, overrides: $evidence);
        $response = Api::as($by)->post(Observed::path($incident), Observed::body($item, ['summary' => $summary, ...$overrides]))->assertCreated();

        return Json::string($response, 'observation.reference');
    }
}
