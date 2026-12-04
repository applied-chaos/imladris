<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Access\AccessRequirement;
use App\Models\Principal;
use Closure;
use Illuminate\Http\Request;
use ReflectionMethod;
use Symfony\Component\HttpFoundation\Response;

/** Runs the `AccessRequirement` attributes of the matched controller method ahead of FormRequest validation. */
final class AuthoriseRoute
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user();
        $route = $request->route();
        $controller = $route?->getControllerClass();
        if ($principal instanceof Principal && $route !== null && $controller !== null) {
            $method = new ReflectionMethod($controller, $route->getActionMethod() === $controller ? '__invoke' : $route->getActionMethod());
            foreach ($method->getAttributes(AccessRequirement::class, \ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                $attribute->newInstance()->check($request, $principal);
            }
        }

        return $next($request);
    }
}
