<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\PrincipalData;
use App\Models\Principal;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;

final class WhoAmIController extends Controller
{
    /**
     * The authenticated principal behind this session or bearer token.
     */
    #[Response(200, 'The authenticated principal', type: 'PrincipalData')]
    public function __invoke(Request $request): PrincipalData
    {
        /** @var Principal $principal */
        $principal = $request->user();

        return PrincipalData::fromPrincipal($principal);
    }
}
