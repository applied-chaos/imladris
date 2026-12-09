<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Auth\InvalidIdentity;
use App\Auth\MfaRequired;
use App\Auth\NotAllowed;
use App\Auth\OidcSession;
use App\Auth\RecheckGroups;
use App\Auth\SignIn;
use App\Auth\SignInProviders;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Laravel\Socialite\Two\InvalidStateException;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;

final class SignInController extends Controller
{
    public function show(SignInProviders $providers): View|RedirectResponse
    {
        if (Auth::guard('web')->check()) {
            return redirect()->route('home');
        }

        return view('auth.login', [
            'providers' => array_map(
                static fn (string $name): array => ['name' => $name, 'label' => $providers->label($name)],
                $providers->available(),
            ),
        ]);
    }

    public function redirect(SignInProviders $providers, string $provider): SymfonyRedirect
    {
        return $providers->get($provider)->redirect();
    }

    public function callback(Request $request, string $provider, SignInProviders $providers, SignIn $signIn, OidcSession $session, RecheckGroups $recheck): RedirectResponse|Response
    {
        $driver = $providers->get($provider);
        if ($request->query('error') !== null) {
            return $this->failed('The sign-in provider refused the login.');
        }

        try {
            $identity = $driver->identity();
            $principal = $signIn($identity);
        } catch (NotAllowed) {
            Log::notice('Sign-in refused by the allowlist', ['provider' => $provider]);

            return response()->view('auth.refused', status: 403);
        } catch (MfaRequired $e) {
            Log::notice('Sign-in refused: second factor not reported', ['provider' => $provider]);

            return response()->view('auth.mfa-required', ['why' => $e->getMessage()], 403);
        } catch (InvalidStateException|RequestException|InvalidIdentity $e) {
            Log::warning('Sign-in failed', ['provider' => $provider, 'exception' => $e::class, 'message' => $e->getMessage()]);

            return $this->failed('Login failed. Try again, or ask an administrator if it keeps happening.');
        }

        Auth::guard('web')->login($principal);
        $request->session()->regenerate();
        $recheck->checked($principal);
        $session->begin($request->session());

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
