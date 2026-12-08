<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Account;

use App\Accounts\Avatars;
use App\Data\AccountData;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AccountSettingsController extends Controller
{
    public function __invoke(Request $request, Avatars $avatars): Response
    {
        return Inertia::render('Account/Index', ['account' => AccountData::fromPrincipal($this->principal($request), $avatars)]);
    }
}
