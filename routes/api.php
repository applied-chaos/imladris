<?php

declare(strict_types=1);

use App\Http\Controllers\AgentTokenController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WhoAmIController;
use Illuminate\Support\Facades\Route;

Route::middleware('principal')->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');

    Route::get('/settings', [SettingsController::class, 'show'])->name('api.settings.show');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('api.settings.update');

    Route::get('/incidents', [IncidentController::class, 'index'])->name('api.incidents.index');
    Route::post('/incidents', [IncidentController::class, 'store'])->name('api.incidents.store');

    Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
        Route::get('/', [IncidentController::class, 'show'])->name('api.incidents.show');
        Route::patch('/', [IncidentController::class, 'update'])->name('api.incidents.update');
        Route::get('/audit', [AuditController::class, 'index'])->name('api.incidents.audit');
        Route::get('/members', [MemberController::class, 'index'])->name('api.members.index');
        Route::post('/members', [MemberController::class, 'store'])->name('api.members.store');
        Route::patch('/members/{username}', [MemberController::class, 'update'])->name('api.members.update');
        Route::delete('/members/{username}', [MemberController::class, 'destroy'])->name('api.members.destroy');
        Route::get('/agent-tokens', [AgentTokenController::class, 'index'])->name('api.agent-tokens.index');
        Route::post('/agent-tokens', [AgentTokenController::class, 'store'])->name('api.agent-tokens.store');
        Route::delete('/agent-tokens/{id}', [AgentTokenController::class, 'destroy'])->name('api.agent-tokens.destroy');
    });
});
