<?php

declare(strict_types=1);

use App\Http\Controllers\AgentTokenController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\ReferenceDataController;
use App\Http\Controllers\ReferenceImportController;
use App\Http\Controllers\ReferenceProposalController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\WhoAmIController;
use App\Http\Requests\ReferenceRef;
use Illuminate\Support\Facades\Route;

Route::middleware('principal')->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');

    Route::get('/settings', [SettingsController::class, 'show'])->name('api.settings.show');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('api.settings.update');

    Route::get('/incidents', [IncidentController::class, 'index'])->name('api.incidents.index');
    Route::post('/incidents', [IncidentController::class, 'store'])->name('api.incidents.store');

    $ref = ['ref' => ReferenceRef::ROUTE];
    Route::get('/reference-data', [ReferenceDataController::class, 'index'])->name('api.reference.index');
    Route::post('/reference-data', [ReferenceDataController::class, 'store'])->name('api.reference.store');
    Route::get('/reference-data/{ref}', [ReferenceDataController::class, 'show'])->where($ref)->name('api.reference.show');
    Route::patch('/reference-data/{ref}', [ReferenceDataController::class, 'update'])->where($ref)->name('api.reference.update');

    Route::post('/reference-data/{ref}/relations', [ReferenceDataController::class, 'relate'])->where($ref)->name('api.reference.relate');
    Route::post('/reference-data/imports', [ReferenceImportController::class, 'store'])->name('api.reference.imports.store');
    Route::get('/reference-data/imports/{id}', [ReferenceImportController::class, 'show'])->whereUuid('id')->name('api.reference.imports.show');
    Route::get('/reference-data/proposals', [ReferenceProposalController::class, 'index'])->name('api.reference.proposals.index');
    Route::post('/reference-data/proposals', [ReferenceProposalController::class, 'store'])->name('api.reference.proposals.store');
    Route::post('/reference-data/proposals/{id}/accept', [ReferenceProposalController::class, 'accept'])->whereUuid('id')->name('api.reference.proposals.accept');
    Route::post('/reference-data/proposals/{id}/reject', [ReferenceProposalController::class, 'reject'])->whereUuid('id')->name('api.reference.proposals.reject');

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
