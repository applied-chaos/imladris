<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\OidcSession;
use App\Auth\RecheckGroups;
use App\Auth\RecheckResult;
use App\Models\Principal;
use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnforceSessionPolicy
{
    public function __construct(private readonly OidcSession $oidc, private readonly RecheckGroups $recheck) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $guard = Auth::guard('web');
        $principal = $guard->user();

        if ($request->hasSession() && $principal instanceof Principal) {
            $session = $request->session();

            if ($principal->isAgent() || $this->oidc->isPastAbsoluteLimit($session)) {
                $this->end($guard, $session);
            } elseif (($this->recheck)($principal) !== RecheckResult::Current) {
                $this->end($guard, $session);
            }
        }

        return $next($request);
    }

    private function end(StatefulGuard $guard, Session $session): void
    {
        $guard->logout();
        $session->invalidate();
    }
}
