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
 * The route's `{incident}` (never the body) must grant the Capability; a missing Incident is also 403, so references cannot be probed.
 * `or` names a second Capability that also passes. Take `string $incident` (an `Incident` parameter would 404 first) and read it with `Controller::incident()`.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final readonly class RequiresCapability implements AccessRequirement
{
    public const string REQUEST_KEY = 'incident';

    public function __construct(public Capability $capability, public string $parameter = 'incident', public ?Capability $or = null) {}

    public function check(Request $request, Principal $principal): void
    {
        $value = $request->route($this->parameter);
        $incident = match (true) {
            $value instanceof Incident => $value,
            is_string($value) => Incident::findByIdOrReference($value),
            default => null,
        };
        $standing = Standing::of($principal);
        if ($incident === null || ! ($standing->can($this->capability, $incident) || ($this->or !== null && $standing->can($this->or, $incident)))) {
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
