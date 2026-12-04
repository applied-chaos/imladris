<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\RecheckGroups;
use App\Auth\RecheckResult;
use App\Models\Principal;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RecheckBearerPrincipal
{
    public function __construct(private readonly RecheckGroups $recheck) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user();

        if ($principal instanceof Principal && ($this->recheck)($principal) !== RecheckResult::Current) {
            throw new AuthenticationException;
        }

        return $next($request);
    }
}
