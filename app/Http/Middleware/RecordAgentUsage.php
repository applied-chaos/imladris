<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Agents\AgentToken;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Agent tokens only count if they were issued for an Incident and are still active; each use is recorded. */
final class RecordAgentUsage
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $principal = $request->user();

        if ($principal instanceof Principal && $principal->kind === PrincipalKind::Agent) {
            $tokenId = $principal->currentTokenId();
            $token = $tokenId === null ? null : AgentToken::query()->where('passport_token_id', $tokenId)->first();
            if ($token === null || ! $token->isActive()) {
                throw new AuthenticationException;
            }
            $token->recordUse($request->ip());
        }

        return $next($request);
    }
}
