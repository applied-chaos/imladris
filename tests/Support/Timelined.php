<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Entities\Entity;
use App\Incidents\Incident;
use App\Models\Principal;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Fixtures for tests of the master timeline: one Incident's worth of Observations, Assertions and Actions at known times. */
final class Timelined
{
    /** @param array<array-key, mixed> $query */
    public static function path(Incident $incident, array $query = []): string
    {
        return "/api/v1/incidents/{$incident->reference}/timeline".($query === [] ? '' : '?'.http_build_query($query));
    }

    /**
     * References in the order a response lists them.
     *
     * @param  TestResponse<Response>  $response
     * @return list<string>
     */
    public static function references(TestResponse $response, string $key = 'data'): array
    {
        return Json::column($response, 'reference', $key);
    }

    /**
     * An Assertion on `$subject`, claimed to have happened in the given interval (both null leaves the time unknown).
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function assertion(Incident $incident, Principal $by, Entity $subject, ?string $earliest, ?string $latest, array $overrides = []): string
    {
        $occurred = $earliest === null && $latest === null ? [] : ['occurred' => ['earliest' => $earliest, 'latest' => $latest]];
        $response = Api::as($by)->post(Asserted::path($incident), Asserted::body($subject, [...$occurred, ...$overrides]))->assertCreated();

        return Json::string($response, 'reference');
    }

    /**
     * An Action on `$target`, in the given interval (both null leaves the time unknown).
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function action(Incident $incident, Principal $by, Entity $target, ?string $earliest, ?string $latest, array $overrides = []): string
    {
        $occurred = $earliest === null && $latest === null ? [] : ['occurred' => ['earliest' => $earliest, 'latest' => $latest]];
        $response = Api::as($by)->post(Acted::path($incident), Acted::body($target, [...$occurred, ...$overrides]))->assertCreated();

        return Json::string($response, 'reference');
    }
}
