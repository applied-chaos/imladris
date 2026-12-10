<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\IncidentNavigationData;
use App\Data\PrincipalData;
use App\Data\ReverbClientData;
use App\Http\Access\RequiresCapability;
use App\Incidents\Capability;
use App\Incidents\Incident;
use App\Incidents\IncidentNavigation;
use App\Incidents\Standing;
use App\Models\Principal;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * `auth.user` is the signed-in person and `auth.capabilities` what they hold on at least one Incident; `incident` drives the Incident side navigation (null off Incident pages); `reverb` is the public Reverb address for the Echo client (null when live updates are off).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => fn (): ?PrincipalData => $this->user($request),
                'capabilities' => fn (): array => $this->capabilities($request),
            ],
            'incident' => fn (): ?IncidentNavigationData => $this->incident($request),
            'reverb' => fn (): ?ReverbClientData => ReverbClientData::fromConfig(),
        ];
    }

    /** Set only where `#[RequiresCapability]` authorised an Incident for this request. */
    private function incident(Request $request): ?IncidentNavigationData
    {
        $principal = $request->user();
        $incident = $request->attributes->get(RequiresCapability::REQUEST_KEY);

        return $principal instanceof Principal && $incident instanceof Incident ? IncidentNavigation::for($principal, $incident) : null;
    }

    /** @return list<string> */
    private function capabilities(Request $request): array
    {
        $principal = $request->user();

        return $principal instanceof Principal
            ? array_map(static fn (Capability $capability): string => $capability->value, Standing::of($principal)->anywhere())
            : [];
    }

    private function user(Request $request): ?PrincipalData
    {
        $principal = $request->user();

        return $principal instanceof Principal ? PrincipalData::fromPrincipal($principal) : null;
    }
}
