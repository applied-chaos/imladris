<?php

declare(strict_types=1);

use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\WhoAmIController;
use Illuminate\Support\Facades\Route;

Route::middleware('principal')->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');
});
