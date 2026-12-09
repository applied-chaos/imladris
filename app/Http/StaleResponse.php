<?php

declare(strict_types=1);

namespace App\Http;

use App\Auth\Allowlist\AllowlistEntry;
use App\Data\RoleGrantData;
use App\Data\StaleAllowlistEntry;
use App\Data\StaleRoleGrant;
use App\Http\Controllers\AllowlistController;
use App\Incidents\RoleGrant;
use App\Records\StaleRecord;
use Illuminate\Http\JsonResponse;

/** The one place a `StaleRecord` becomes its 409 response: `{message, current}` with the stored record in the route's shape. */
final class StaleResponse
{
    public function __invoke(StaleRecord $stale): ?JsonResponse
    {
        $current = $stale->current;

        return match (true) {
            $current instanceof AllowlistEntry => response()->json(new StaleAllowlistEntry($stale->getMessage(), AllowlistController::entry($current)), 409),
            $current instanceof RoleGrant => response()->json(new StaleRoleGrant($stale->getMessage(), RoleGrantData::fromGrant($current->load(['incident', 'principal', 'author']))), 409),
            default => null,
        };
    }
}
