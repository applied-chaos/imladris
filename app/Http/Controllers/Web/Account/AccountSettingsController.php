<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Account;

use App\Accounts\Avatars;
use App\Data\AccountData;
use App\Http\Controllers\Controller;
use App\Models\PrincipalKind;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class AccountSettingsController extends Controller
{
    public function __invoke(Request $request, Avatars $avatars): Response
    {
        $principal = $this->principal($request);
        if ($principal->kind !== PrincipalKind::Human) {
            throw new NotFoundHttpException;
        }

        return Inertia::render('Account/Index', ['account' => AccountData::fromPrincipal($principal, $avatars)]);
    }
}
