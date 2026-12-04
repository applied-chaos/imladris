<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Data\IncidentContextData;
use App\Data\PrincipalData;
use App\Incidents\IncidentAccess;
use App\Models\Principal;
use App\Web\IncidentContext;
use Illuminate\Http\Request;
use Inertia\Middleware;

final class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    /**
     * `auth.user` is the signed-in person; `incident` is set on any route whose method carries `#[RequiresRole]`
     * (that is how `IncidentLayout` gets its switcher and section counts), and is null elsewhere.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => ['user' => fn (): ?PrincipalData => $this->user($request)],
            'incident' => fn (): ?IncidentContextData => $this->incident($request),
        ];
    }

    private function user(Request $request): ?PrincipalData
    {
        $principal = $request->user();

        return $principal instanceof Principal ? PrincipalData::fromPrincipal($principal) : null;
    }

    private function incident(Request $request): ?IncidentContextData
    {
        $access = $request->attributes->get(IncidentAccess::class);

        return $access instanceof IncidentAccess ? app(IncidentContext::class)->for($access) : null;
    }
}
