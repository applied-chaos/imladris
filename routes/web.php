<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use App\Http\Controllers\SignInController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->middleware('auth:web')->name('home');

Route::get('/login', [SignInController::class, 'show'])->name('login');
// `/auth/oidc/callback` is the redirect URI already registered with identity providers; unknown or disabled providers 404.
Route::get('/auth/{provider}/redirect', [SignInController::class, 'redirect'])->where('provider', '[a-z][a-z0-9-]*')->name('signin.redirect');
Route::get('/auth/{provider}/callback', [SignInController::class, 'callback'])->where('provider', '[a-z][a-z0-9-]*')->name('signin.callback');
Route::post('/logout', [SignInController::class, 'logout'])->name('logout');

// One file per area in routes/web/, signed-in pages only. `authorise` runs each method's access attributes (#[RequiresAdmin]).
Route::middleware(['auth:web', 'authorise'])->group(function (): void {
    $files = glob(__DIR__.'/web/*.php') ?: [];
    sort($files);
    foreach ($files as $file) {
        require $file;
    }
});

// Never registered outside the local environment, so a deployed app has no way in but its sign-in providers.
if (app()->environment('local')) {
    require __DIR__.'/dev.php';
}
