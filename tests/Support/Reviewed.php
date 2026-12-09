<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Incidents\Incident;
use App\Incidents\Role;
use App\Models\Principal;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;

/** Fixtures for tests of Reviews: proposed Assertions at known Revisions, and a Reviewer to judge them. */
final class Reviewed
{
    /** Moves the clock to `$time` on 2026-12-10 and keeps every caller's sign-in fresh, so a jump of hours does not trigger the 15-minute recheck. */
    public static function at(string $time): void
    {
        Date::setTestNow("2026-12-10 {$time}");
        Principal::query()->update(['groups_checked_at' => Date::now()]);
    }

    public static function path(Incident $incident, string $reference, string $suffix = '/reviews'): string
    {
        return Asserted::path($incident, "/{$reference}{$suffix}");
    }

    /** @return array{Api, Principal} a Reviewer's client and the Reviewer */
    public static function reviewer(Incident $incident): array
    {
        $reviewer = Incidents::holding(Role::Reviewer, $incident);

        return [Api::as($reviewer), $reviewer];
    }

    /**
     * Proposes an Assertion supported by `$links` (none makes a Hypothesis) and returns its reference and Revision id.
     *
     * @param  list<array<string, int|string>>  $links
     * @param  array<string, mixed>  $overrides
     * @return array{string, string}
     */
    public static function propose(Incident $incident, Api $api, array $links, array $overrides = []): array
    {
        $response = $api->post(Asserted::path($incident), Asserted::body(Asserted::host(), ['links' => $links, ...$overrides]))->assertCreated();

        return [Json::string($response, 'reference'), Json::string($response, 'revision.id')];
    }

    /** @return array{relation: string, assertion: string, revision: int} a link to Revision `$number` of the Assertion */
    public static function supportsAssertion(string $reference, int $number = 1, string $relation = 'supports'): array
    {
        return ['relation' => $relation, 'assertion' => $reference, 'revision' => $number];
    }

    /** @return TestResponse<Response> */
    public static function review(Api $api, Incident $incident, string $reference, string $revisionId, string $decision = 'accept', string $rationale = 'Checked against the logs.')
    {
        return $api->post(self::path($incident, $reference), ['based_on' => $revisionId, 'decision' => $decision, 'rationale' => $rationale]);
    }
}
