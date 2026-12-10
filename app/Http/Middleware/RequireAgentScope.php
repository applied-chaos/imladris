<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agents\AgentScope;
use App\Http\Api\ApiException;
use App\Models\Principal;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Alias `agent.scope`: an Agent's token must carry the scope the method needs (`agent:read` to read, `agent:write` to write). People are not affected. */
final class RequireAgentScope
{
    /** @param Closure(Request): Response $next */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user();
        if ($principal instanceof Principal && $principal->isAgent()) {
            $write = ! $request->isMethodSafe();
            $allowed = array_filter(AgentScope::cases(), static fn (AgentScope $scope): bool => $scope->allows($write) && $principal->tokenCan($scope->value));
            if ($allowed === []) {
                $needed = $write ? AgentScope::Write : AgentScope::Read;
                throw new ApiException(403, 'token.scope', "This token lacks the {$needed->value} scope.");
            }
        }

        return $next($request);
    }
}
