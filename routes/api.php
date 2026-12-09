<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AllowlistController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\WhoAmIController;
use Illuminate\Support\Facades\Route;

// Order matters: access is decided before the stored-response replay, and a replay before schema_version and validation.
Route::middleware(['principal', 'authorise'])->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');
});

Route::middleware(['principal', 'authorise', 'idempotent', 'schema'])->group(function (): void {
    Route::get('/account', [AccountController::class, 'show'])->name('api.account.show');
    Route::patch('/account', [AccountController::class, 'update'])->name('api.account.update');
    Route::post('/account/avatar', [AccountController::class, 'upload'])->name('api.account.avatar.upload');
    Route::delete('/account/avatar', [AccountController::class, 'removeUpload'])->name('api.account.avatar.remove');

    Route::get('/settings/allowlist', [AllowlistController::class, 'index'])->name('api.allowlist.index');
    Route::post('/settings/allowlist', [AllowlistController::class, 'store'])->name('api.allowlist.store');
    Route::patch('/settings/allowlist/{entry}', [AllowlistController::class, 'update'])->whereUuid('entry')->name('api.allowlist.update');
    Route::delete('/settings/allowlist/{entry}', [AllowlistController::class, 'destroy'])->whereUuid('entry')->name('api.allowlist.destroy');
});
