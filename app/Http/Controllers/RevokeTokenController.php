<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\TokenRevocation;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class RevokeTokenController extends Controller
{
    /**
     * Revoke the access token used for this request and its refresh token (CLI logout).
     */
    #[Response(204, 'The token and its refresh token are revoked')]
    public function __invoke(Request $request): \Illuminate\Http\Response
    {
        $principal = $this->principal($request);
        $tokenId = $principal->currentTokenId();

        if ($tokenId !== null) {
            TokenRevocation::revoke($tokenId);
        }

        return response()->noContent();
    }
}
