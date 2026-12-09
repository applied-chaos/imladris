<?php

declare(strict_types=1);

use App\Assertions\AssertionRefused;
use App\Data\EntityClashData;
use App\Entities\IdentifierClash;
use App\Entities\MergeRefused;
use App\Http\Api\ApiErrors;
use App\Http\Middleware\AuthenticatePrincipal;
use App\Http\Middleware\AuthoriseRoute;
use App\Http\Middleware\EnforceSessionPolicy;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\Idempotent;
use App\Http\Middleware\RequireAgentScope;
use App\Http\Middleware\RequireOpenRun;
use App\Http\Middleware\RequireSchemaVersion;
use App\Http\StaleResponse;
use App\Records\StaleRecord;
use App\Revisions\StaleRevision;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        then: static function (): void {
            require __DIR__.'/../routes/health.php';
        },
    )
    ->withBroadcasting(__DIR__.'/../routes/channels.php', ['middleware' => ['web', 'auth:web']])
    ->withMiddleware(function (Middleware $middleware): void {
        // TLS ends at the operator's reverse proxy; without this every URL and redirect comes out as plain http.
        $middleware->trustProxies(at: in_array($proxies = getenv('TRUSTED_PROXIES'), [false, ''], true) ? null : $proxies);
        $middleware->web(append: [EnforceSessionPolicy::class, HandleInertiaRequests::class]);
        $middleware->appendToPriorityList(after: StartSession::class, append: EnforceSessionPolicy::class);
        $middleware->alias([
            'principal' => AuthenticatePrincipal::class,
            'authorise' => AuthoriseRoute::class,
            'idempotent' => Idempotent::class,
            'schema' => RequireSchemaVersion::class,
            'agent.scope' => RequireAgentScope::class,
            'run.open' => RequireOpenRun::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->dontReport([StaleRecord::class, StaleRevision::class, IdentifierClash::class, MergeRefused::class, AssertionRefused::class]);
        $exceptions->render(static fn (Throwable $e, Request $request) => app(ApiErrors::class)($e, $request));
        $exceptions->render(static fn (StaleRecord $stale) => app(StaleResponse::class)($stale));
        $exceptions->render(static fn (StaleRevision $stale) => app(StaleResponse::class)->revision($stale));
        $exceptions->render(static fn (IdentifierClash $clash) => response()->json(EntityClashData::fromClash($clash), 409));
        // Inertia shows a non-Inertia error response in a modal; a full page load shows the branded error page instead.
        $exceptions->respond(static fn (Response $response, Throwable $e, Request $request): Response => $request->hasHeader('X-Inertia') && $request->isMethod('GET') && $response->getStatusCode() >= 400
            ? Inertia::location($request->fullUrl())
            : $response);
    })->create();
