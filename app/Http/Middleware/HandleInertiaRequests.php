<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\IncidentContextData;
use App\Data\PrincipalData;
use App\Data\ReverbClientData;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use App\Review\Reviews;
use App\Web\IncidentContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * `auth.user` is the signed-in person; `review_total` is the cross-Incident review count for the top bar; `incident` is set on any route whose method carries `#[RequiresRole]`
     * (that is how `IncidentLayout` gets its switcher and section counts), and is null elsewhere; `reverb` is the public Reverb address for the Echo client (null when live updates are off).
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => fn (): ?PrincipalData => $this->user($request)],
            'incident' => fn (): ?IncidentContextData => $this->incident($request),
            'reverb' => fn (): ?ReverbClientData => ReverbClientData::fromConfig(),
            'review_total' => fn (): int => $this->reviewTotal($request),
        ];
    }

    private function user(Request $request): ?PrincipalData
    {
        $principal = $request->user();

        return $principal instanceof Principal ? PrincipalData::fromPrincipal($principal) : null;
    }

    /** Proposed claims across every open Incident the signed-in person may review in. */
    private function reviewTotal(Request $request): int
    {
        $principal = $request->user();

        return $principal instanceof Principal ? app(Reviews::class)->reviewableCount($principal) : 0;
    }

    private function incident(Request $request): ?IncidentContextData
    {
        $access = $request->attributes->get(IncidentAccess::class);

        return $access instanceof IncidentAccess ? app(IncidentContext::class)->for($access) : null;
    }
}
