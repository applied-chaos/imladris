<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\InvalidIdentity;
use App\Auth\OidcClient;
use App\Auth\OidcSession;
use App\Auth\RecheckGroups;
use App\Auth\SyncPrincipal;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

final class OidcLoginController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function redirect(OidcClient $client): SymfonyRedirect
    {
        return $client->provider()->redirect();
    }

    public function callback(Request $request, OidcClient $client, SyncPrincipal $sync, OidcSession $oidc, RecheckGroups $recheck): RedirectResponse
    {
        if ($request->query('error') !== null) {
            return $this->failed('The identity provider refused the login.');
        }

        try {
            $identity = $client->provider()->identity();
            $principal = $sync($identity->claims);
        } catch (InvalidStateException|RequestException|InvalidIdentity $e) {
            Log::warning('OIDC login failed', ['exception' => $e::class, 'message' => $e->getMessage()]);

            return $this->failed('Login failed. Try again, or ask an administrator if it keeps happening.');
        }

        Auth::guard('web')->login($principal);
        $request->session()->regenerate();
        $recheck->remember($principal, $identity->refreshToken);
        $oidc->begin($request->session());

        return redirect()->intended('/');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }

    private function failed(string $message): RedirectResponse
    {
        return redirect('/login')->withErrors(['login' => $message]);
    }
}
