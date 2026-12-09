<?php

declare(strict_types=1);

namespace App\Http\Access;

use App\Http\Api\ApiException;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\Standing;
use App\Models\Principal;
use App\Purges\Frozen;
use Attribute;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * The route's Incident (UUID or `INC-1`, taken from the `{incident}` route parameter, never the body) must grant the caller
 * the Capability. An Incident that does not exist is also 403, so a reference cannot be probed. Declare the controller
 * parameter as `string $incident` (not `Incident`, which would 404 before this runs) and read it with `Controller::incident()`.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresCapability implements AccessRequirement
{
    public const string REQUEST_KEY = 'incident';

    public function __construct(public Capability $capability, public string $parameter = 'incident') {}

    public function check(Request $request, Principal $principal): void
    {
        $value = $request->route($this->parameter);
        $incident = match (true) {
            $value instanceof Incident => $value,
            is_string($value) => Incident::findByIdOrReference($value),
            default => null,
        };
        if ($incident === null || ! Standing::of($principal)->can($this->capability, $incident)) {
            throw new AccessDeniedHttpException("Requires {$this->capability->value} on this Incident");
        }

        if (! $request->isMethodSafe() && Frozen::incident($incident)) {
            throw $incident->purged_at !== null
                ? new ApiException(409, 'incident.purged', "{$incident->reference} was purged by an Administrator and takes no more changes.")
                : new ApiException(409, 'incident.purging', "{$incident->reference} is being purged by an Administrator and takes no more changes.");
        }

        $request->attributes->set(self::REQUEST_KEY, $incident);
    }
}
