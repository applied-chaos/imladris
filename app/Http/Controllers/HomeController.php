<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

final class HomeController extends Controller
{
    public function __invoke(): RedirectResponse
    {
        return redirect()->route(Auth::guard('web')->check() ? 'incidents.index' : 'login');
    }
}
