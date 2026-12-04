<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Agents\AgentTokens;
use App\Models\Principal;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;

final class RevokeTokenController extends Controller
{
    public function __construct(private readonly AgentTokens $agentTokens) {}

    /**
     * Revoke the access token used for this request and its refresh token (CLI logout).
     */
    #[Response(204, 'The token and its refresh token are revoked')]
    public function __invoke(Request $request): \Illuminate\Http\Response
    {
        /** @var Principal $principal */
        $principal = $request->user();
        $tokenId = $principal->currentTokenId();

        if ($tokenId !== null) {
            DB::transaction(function () use ($tokenId, $principal): void {
                $this->agentTokens->markRevokedByPassportToken($tokenId, $principal);
                Passport::refreshToken()->newQuery()->where('access_token_id', $tokenId)->update(['revoked' => true]);
                Passport::token()->newQuery()->whereKey($tokenId)->update(['revoked' => true]);
            });
        }

        return response()->noContent();
    }
}
