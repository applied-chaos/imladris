<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AllowlistController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\RoleGrantController;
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

    Route::get('/incidents', [IncidentController::class, 'index'])->name('api.incidents.index');
    Route::post('/incidents', [IncidentController::class, 'store'])->name('api.incidents.store');
    Route::get('/incidents/{incident}', [IncidentController::class, 'show'])->name('api.incidents.show');
    Route::post('/incidents/{incident}/sub-incidents', [IncidentController::class, 'storeSub'])->name('api.incidents.sub.store');
    Route::get('/incidents/{incident}/grants', [RoleGrantController::class, 'index'])->name('api.incidents.grants.index');
    Route::post('/incidents/{incident}/grants', [RoleGrantController::class, 'store'])->name('api.incidents.grants.store');
    Route::delete('/incidents/{incident}/grants/{grant}', [RoleGrantController::class, 'destroy'])->whereUuid('grant')->name('api.incidents.grants.destroy');

    Route::get('/incidents/{incident}/evidence', [EvidenceController::class, 'index'])->name('api.evidence.index');
    Route::post('/incidents/{incident}/evidence', [EvidenceController::class, 'store'])->name('api.evidence.store');
    Route::post('/incidents/{incident}/evidence/by-uri', [EvidenceController::class, 'storeByUri'])->name('api.evidence.store-by-uri');
    Route::get('/incidents/{incident}/evidence/{evidence}', [EvidenceController::class, 'show'])->name('api.evidence.show');
    Route::get('/incidents/{incident}/evidence/{evidence}/upload', [EvidenceController::class, 'upload'])->name('api.evidence.upload');
    Route::post('/incidents/{incident}/evidence/{evidence}/complete', [EvidenceController::class, 'complete'])->name('api.evidence.complete');
});
