<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Incidents\Incident;
use App\Incidents\Role;

/** Fixtures for tests of reports and Published Reports. */
final class Reported
{
    public static function path(Incident $incident, ?string $asOf = null): string
    {
        return "/api/v1/incidents/{$incident->reference}/report".($asOf === null ? '' : '?'.http_build_query(['as_of' => $asOf]));
    }

    public static function publishPath(Incident $incident, string $suffix = ''): string
    {
        return "/api/v1/incidents/{$incident->reference}/reports{$suffix}";
    }

    public static function reviewer(Incident $incident): Api
    {
        return Api::as(Incidents::holding(Role::Reviewer, $incident));
    }

    /**
     * A new Revision of a proposal made with `Asserted::body(host)`: the same claim in other words.
     *
     * @return array<string, mixed>
     */
    public static function revision(string $basedOn, string $statement): array
    {
        return Asserted::body(Asserted::host(), ['based_on' => $basedOn, 'statement' => $statement, 'reason' => 'Reworded']);
    }
}
