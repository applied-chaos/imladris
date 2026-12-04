<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Health\CheckHealth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

final class HomeController extends Controller
{
    public function __invoke(CheckHealth $check): Response|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('incidents.index');
        }

        return Inertia::render('Home', ['health' => $check()]);
    }
}
