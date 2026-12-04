<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Incidents\Incident;
use App\Incidents\IncidentAccess;
use App\Incidents\IncidentStatus;
use App\Models\Principal;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A closed Incident is read-only until a Lead reopens it. Routes that must still work while closed (status, exports,
 * reports, revoking an Agent token) opt out with `withoutMiddleware()`. Non-members pass through so they still get the 404.
 */
final class RejectWritesToClosedIncident
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->route('code');
        $principal = $request->user();
        if ($request->isMethodSafe() || ! is_string($code) || ! $principal instanceof Principal) {
            return $next($request);
        }

        $incident = Incident::query()->where('code', $code)->first();
        if ($incident === null || $incident->status !== IncidentStatus::Closed || IncidentAccess::roleOf($principal, $incident) === null) {
            return $next($request);
        }

        return new JsonResponse(['message' => "{$code} is closed; a Lead must reopen it to change it."], 423);
    }
}
