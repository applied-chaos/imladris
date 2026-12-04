<?php

declare(strict_types=1);

use App\Http\Controllers\AgentTokenController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\EvidenceUploadController;
use App\Http\Controllers\FindingCitationController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MergeController;
use App\Http\Controllers\ObservationCitationController;
use App\Http\Controllers\ObservationController;
use App\Http\Controllers\ReferenceDataController;
use App\Http\Controllers\ReferenceImportController;
use App\Http\Controllers\ReferenceProposalController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\UploadPolicyController;
use App\Http\Controllers\WhoAmIController;
use App\Http\Requests\ReferenceRef;
use Illuminate\Support\Facades\Route;

Route::middleware('principal')->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');

    Route::get('/settings', [SettingsController::class, 'show'])->name('api.settings.show');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('api.settings.update');

    Route::get('/evidence/upload-policy', UploadPolicyController::class)->name('api.evidence.upload-policy');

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

        Route::prefix('/evidence')->where(['evidence' => 'EV-\d+'])->group(function (): void {
            Route::get('/', [EvidenceController::class, 'index'])->name('api.evidence.index');
            Route::post('/', [EvidenceController::class, 'store'])->name('api.evidence.store');
            Route::post('/uploads', [EvidenceUploadController::class, 'begin'])->name('api.evidence.uploads.begin');
            Route::post('/{evidence}/complete', [EvidenceUploadController::class, 'complete'])->name('api.evidence.uploads.complete');
            Route::get('/{evidence}', [EvidenceController::class, 'show'])->name('api.evidence.show');
            Route::put('/{evidence}/restriction', [EvidenceController::class, 'restrict'])->name('api.evidence.restrict');
            Route::delete('/{evidence}/restriction', [EvidenceController::class, 'lift'])->name('api.evidence.lift');
            Route::post('/{evidence}/redactions', [EvidenceController::class, 'redact'])->name('api.evidence.redact');
            Route::get('/{evidence}/custody', [EvidenceController::class, 'custody'])->name('api.evidence.custody');
            Route::post('/{evidence}/custody', [EvidenceController::class, 'recordCustody'])->name('api.evidence.custody.record');
            Route::get('/{evidence}/content', [EvidenceController::class, 'content'])->name('api.evidence.content');
            Route::get('/{evidence}/preview', [EvidenceController::class, 'preview'])->name('api.evidence.preview');
            Route::post('/{evidence}/verify', [EvidenceController::class, 'verify'])->name('api.evidence.verify');
        });

        Route::prefix('/observations')->where(['observation' => '[A-Z]{2}-\d+'])->group(function (): void {
            Route::get('/', [ObservationController::class, 'index'])->name('api.observations.index');
            Route::post('/', [ObservationController::class, 'store'])->name('api.observations.store');
            Route::get('/{observation}', [ObservationController::class, 'show'])->name('api.observations.show');
            Route::patch('/{observation}', [ObservationController::class, 'update'])->name('api.observations.update');
            Route::get('/{observation}/history', [ObservationController::class, 'history'])->name('api.observations.history');
            Route::post('/{observation}/citations', [ObservationCitationController::class, 'store'])->name('api.observations.citations.store');
            Route::delete('/{observation}/citations/{citation}', [ObservationCitationController::class, 'destroy'])->whereUuid('citation')->name('api.observations.citations.destroy');
            Route::get('/{observation}/merge-preview', [MergeController::class, 'preview'])->name('api.observations.merge.preview');
            Route::post('/{observation}/merge', [MergeController::class, 'store'])->name('api.observations.merge.store');
            Route::get('/{observation}/merges', [MergeController::class, 'index'])->name('api.observations.merges');
        });
        Route::prefix('/findings')->where(['finding' => 'FD-\d+'])->group(function (): void {
            Route::get('/', [FindingController::class, 'index'])->name('api.findings.index');
            Route::post('/', [FindingController::class, 'store'])->name('api.findings.store');
            Route::get('/{finding}', [FindingController::class, 'show'])->name('api.findings.show');
            Route::patch('/{finding}', [FindingController::class, 'update'])->name('api.findings.update');
            Route::delete('/{finding}', [FindingController::class, 'destroy'])->name('api.findings.destroy');
            Route::post('/{finding}/citations', [FindingCitationController::class, 'store'])->name('api.findings.citations.store');
            Route::delete('/{finding}/citations/{citation}', [FindingCitationController::class, 'destroy'])->whereUuid('citation')->name('api.findings.citations.destroy');
        });

        Route::post('/merges/{merge}/reverse', [MergeController::class, 'reverse'])->whereUuid('merge')->name('api.merges.reverse');

        Route::get('/agent-tokens', [AgentTokenController::class, 'index'])->name('api.agent-tokens.index');
        Route::post('/agent-tokens', [AgentTokenController::class, 'store'])->name('api.agent-tokens.store');
        Route::delete('/agent-tokens/{id}', [AgentTokenController::class, 'destroy'])->name('api.agent-tokens.destroy');
    });
});
