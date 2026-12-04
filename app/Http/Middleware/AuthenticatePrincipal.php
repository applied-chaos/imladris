<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Request;
use Illuminate\Pipeline\Pipeline;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;

/**
 * Bearer requests are stateless and skip CSRF. Cookie requests get the session stack, the session
 * policy and CSRF. Authentication runs inside each stack so it always sees the session.
 */
final class AuthenticatePrincipal
{
    public function __construct(private readonly Pipeline $pipeline) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $stack = $request->bearerToken() !== null
            ? [Authenticate::class.':api', RecheckBearerPrincipal::class, RecordAgentUsage::class]
            : [
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                EnforceSessionPolicy::class,
                PreventRequestForgery::class,
                Authenticate::class.':web',
            ];

        $response = $this->pipeline->send($request)->through($stack)->then($next);
        assert($response instanceof Response);

        return $response;
    }
}
