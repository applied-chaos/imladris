<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Dev;

use App\Auth\OidcSession;
use App\Auth\RecheckGroups;
use App\Http\Controllers\Controller;
use App\Models\Principal;
use App\Models\PrincipalKind;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Local development only (`routes/dev.php` is required only when APP_ENV is `local`): a session as any username, no IdP. `?admin=1|0` sets Admin, `?to=/path` picks the landing page. */
final class DevLoginController extends Controller
{
    public function __invoke(Request $request, string $username, OidcSession $oidc, RecheckGroups $recheck): RedirectResponse
    {
        abort_unless(app()->environment('local') && preg_match('/^[a-z][a-z0-9._-]{1,63}$/', $username) === 1, 404);

        abort_if(Principal::query()->where('username', $username)->where('kind', PrincipalKind::Agent->value)->exists(), 404);

        $attributes = ['username' => $username, 'display_name' => $username];
        if ($request->has('admin')) {
            $attributes['is_admin'] = $request->boolean('admin');
        }
        $principal = Principal::query()->updateOrCreate(['username' => $username], $attributes);

        Auth::guard('web')->login($principal);
        $request->session()->regenerate();
        $recheck->checked($principal);
        $oidc->begin($request->session());

        $to = $request->string('to')->toString();

        return redirect(str_starts_with($to, '/') && ! str_starts_with($to, '//') ? $to : '/');
    }
}
