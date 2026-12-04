<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use App\Http\Controllers\OidcLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/login', [OidcLoginController::class, 'show'])->name('login');
Route::get('/auth/oidc/redirect', [OidcLoginController::class, 'redirect'])->name('oidc.redirect');
Route::get('/auth/oidc/callback', [OidcLoginController::class, 'callback'])->name('oidc.callback');
Route::post('/logout', [OidcLoginController::class, 'logout'])->name('logout');

// One file per area in routes/web/, signed-in pages only. `authorise` runs each method's #[RequiresRole] / #[RequiresAdmin].
Route::middleware(['auth:web', 'authorise'])->group(function (): void {
    $files = glob(__DIR__.'/web/*.php') ?: [];
    sort($files);
    foreach ($files as $file) {
        require $file;
    }
});

// Never registered outside the local environment, so a deployed app has no way in but OIDC.
if (app()->environment('local')) {
    require __DIR__.'/dev.php';
}
