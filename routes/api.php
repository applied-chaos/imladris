<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\ActionController;
use App\Http\Controllers\AgentController;
use App\Http\Controllers\AgentRunController;
use App\Http\Controllers\AllowlistController;
use App\Http\Controllers\AssertionController;
use App\Http\Controllers\AuditExportController;
use App\Http\Controllers\ClockSkewCorrectionController;
use App\Http\Controllers\EntityController;
use App\Http\Controllers\EstateController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\InvestigationController;
use App\Http\Controllers\ObservationController;
use App\Http\Controllers\ObservationRetractionController;
use App\Http\Controllers\PurgeController;
use App\Http\Controllers\RedactionReviewController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\RoleGrantController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\VulnerabilityController;
use App\Http\Controllers\VulnerabilityInstanceController;
use App\Http\Controllers\WhoAmIController;
use Illuminate\Support\Facades\Route;

// Order matters: access is decided before the stored-response replay, and a replay before schema_version and validation.
Route::middleware(['principal', 'authorise'])->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');
});

// Entities are estate-wide knowledge (ADR 0041, 0047). `run.open` comes before `idempotent`, as for every Agent write.
// `resolve` and `bulk` are registered before `{entity}` so they are never read as a reference.
Route::middleware(['principal', 'authorise', 'agent.scope', 'run.open', 'idempotent', 'schema'])->group(function (): void {
    Route::get('/entities', [EntityController::class, 'index'])->name('api.entities.index');
    Route::get('/entities/resolve', [EntityController::class, 'resolve'])->name('api.entities.resolve');
    Route::post('/entities', [EntityController::class, 'store'])->name('api.entities.store');
    Route::post('/entities/bulk', [EntityController::class, 'bulk'])->name('api.entities.bulk');
    Route::get('/entities/{entity}', [EntityController::class, 'show'])->name('api.entities.show');
    Route::get('/entities/{entity}/observations', [ObservationController::class, 'forEntity'])->name('api.entities.observations');
    Route::get('/entities/{entity}/actions', [ActionController::class, 'forEntity'])->name('api.entities.actions');
    Route::get('/entities/{entity}/revisions', [EntityController::class, 'revisions'])->name('api.entities.revisions');
    Route::patch('/entities/{entity}', [EntityController::class, 'update'])->name('api.entities.update');
    Route::post('/entities/{entity}/merge', [EntityController::class, 'merge'])->name('api.entities.merge');
    Route::post('/entities/{entity}/split', [EntityController::class, 'split'])->name('api.entities.split');
});

// The Vulnerability catalogue is estate-wide like Entities (ADR 0041). `{vulnerability}` is a UUID, a reference or an identifier.
Route::middleware(['principal', 'authorise', 'agent.scope', 'run.open', 'idempotent', 'schema'])->group(function (): void {
    Route::get('/vulnerabilities', [VulnerabilityController::class, 'index'])->name('api.vulnerabilities.index');
    Route::post('/vulnerabilities', [VulnerabilityController::class, 'store'])->name('api.vulnerabilities.store');
    Route::get('/vulnerabilities/{vulnerability}', [VulnerabilityController::class, 'show'])->name('api.vulnerabilities.show');
    Route::get('/vulnerabilities/{vulnerability}/revisions', [VulnerabilityController::class, 'revisions'])->name('api.vulnerabilities.revisions');
    Route::get('/vulnerabilities/{vulnerability}/instances', [VulnerabilityController::class, 'instances'])->name('api.vulnerabilities.instances');
    Route::patch('/vulnerabilities/{vulnerability}', [VulnerabilityController::class, 'update'])->name('api.vulnerabilities.update');
    Route::get('/entities/{entity}/vulnerability-instances', [VulnerabilityInstanceController::class, 'forEntity'])->name('api.entities.vulnerability-instances');
});

// The Estate overview reads State Assertions of every Incident the caller may read (ADR 0045).
Route::middleware(['principal', 'authorise', 'agent.scope', 'run.open', 'idempotent', 'schema'])->group(function (): void {
    Route::get('/estate', EstateController::class)->name('api.estate');
});

// Search reads every Incident the caller may read; each kind of result is filtered by that kind's own rule.
Route::middleware(['principal', 'authorise', 'agent.scope', 'run.open', 'idempotent', 'schema'])->group(function (): void {
    Route::get('/search', SearchController::class)->name('api.search');
});

// Agent Runs are written by Agents only, so the key is always required; opening and closing a Run need no open Run.
Route::middleware(['principal', 'authorise', 'agent.scope', 'idempotent:required', 'schema'])->group(function (): void {
    Route::get('/agent-runs', [AgentRunController::class, 'index'])->name('api.agent-runs.index');
    Route::post('/agent-runs', [AgentRunController::class, 'store'])->name('api.agent-runs.store');
    Route::get('/agent-runs/{run}', [AgentRunController::class, 'show'])->whereUuid('run')->name('api.agent-runs.show');
    Route::post('/agent-runs/{run}/close', [AgentRunController::class, 'close'])->whereUuid('run')->name('api.agent-runs.close');
});

// An Agent write needs an open Run and an Idempotency-Key (`idempotent` insists for Agents). The Run is checked first so a
// refusal for a missing Run is never stored: the Agent opens one and retries with the same key.
Route::middleware(['principal', 'authorise', 'agent.scope', 'run.open', 'idempotent', 'schema'])->group(function (): void {
    Route::get('/account', [AccountController::class, 'show'])->name('api.account.show');
    Route::patch('/account', [AccountController::class, 'update'])->name('api.account.update');
    Route::post('/account/avatar', [AccountController::class, 'upload'])->name('api.account.avatar.upload');
    Route::delete('/account/avatar', [AccountController::class, 'removeUpload'])->name('api.account.avatar.remove');

    Route::get('/settings/allowlist', [AllowlistController::class, 'index'])->name('api.allowlist.index');
    Route::post('/settings/allowlist', [AllowlistController::class, 'store'])->name('api.allowlist.store');
    Route::patch('/settings/allowlist/{entry}', [AllowlistController::class, 'update'])->whereUuid('entry')->name('api.allowlist.update');
    Route::delete('/settings/allowlist/{entry}', [AllowlistController::class, 'destroy'])->whereUuid('entry')->name('api.allowlist.destroy');

    Route::get('/agents', [AgentController::class, 'index'])->name('api.agents.index');
    Route::post('/agents', [AgentController::class, 'store'])->name('api.agents.store');
    Route::patch('/agents/{agent}', [AgentController::class, 'update'])->whereUuid('agent')->name('api.agents.update');
    Route::get('/agents/{agent}/tokens', [AgentController::class, 'tokens'])->whereUuid('agent')->name('api.agents.tokens.index');
    Route::post('/agents/{agent}/tokens', [AgentController::class, 'issue'])->whereUuid('agent')->name('api.agents.tokens.issue');
    Route::delete('/agents/{agent}/tokens/{token}', [AgentController::class, 'revoke'])->whereUuid('agent')->name('api.agents.tokens.revoke');

    Route::get('/purges', [PurgeController::class, 'index'])->name('api.purges.index');
    Route::post('/purges', [PurgeController::class, 'store'])->name('api.purges.store');
    Route::get('/purges/{purge}', [PurgeController::class, 'show'])->whereUuid('purge')->name('api.purges.show');

    Route::get('/incidents', [IncidentController::class, 'index'])->name('api.incidents.index');
    Route::post('/incidents', [IncidentController::class, 'store'])->name('api.incidents.store');
    Route::get('/incidents/{incident}', [IncidentController::class, 'show'])->name('api.incidents.show');
    Route::post('/incidents/{incident}/sub-incidents', [IncidentController::class, 'storeSub'])->name('api.incidents.sub.store');
    Route::get('/incidents/{incident}/audit-export', AuditExportController::class)->name('api.incidents.audit-export');
    Route::get('/incidents/{incident}/grants', [RoleGrantController::class, 'index'])->name('api.incidents.grants.index');
    Route::post('/incidents/{incident}/grants', [RoleGrantController::class, 'store'])->name('api.incidents.grants.store');
    Route::delete('/incidents/{incident}/grants/{grant}', [RoleGrantController::class, 'destroy'])->whereUuid('grant')->name('api.incidents.grants.destroy');

    Route::get('/incidents/{incident}/evidence', [EvidenceController::class, 'index'])->name('api.evidence.index');
    Route::post('/incidents/{incident}/evidence', [EvidenceController::class, 'store'])->name('api.evidence.store');
    Route::post('/incidents/{incident}/evidence/by-uri', [EvidenceController::class, 'storeByUri'])->name('api.evidence.store-by-uri');
    Route::get('/incidents/{incident}/evidence/{evidence}', [EvidenceController::class, 'show'])->name('api.evidence.show');
    Route::get('/incidents/{incident}/evidence/{evidence}/upload', [EvidenceController::class, 'upload'])->name('api.evidence.upload');
    Route::get('/incidents/{incident}/evidence/{evidence}/content', [EvidenceController::class, 'content'])->name('api.evidence.content');
    Route::get('/incidents/{incident}/observations', [ObservationController::class, 'index'])->name('api.observations.index');
    Route::post('/incidents/{incident}/observations', [ObservationController::class, 'store'])->name('api.observations.store');
    Route::post('/incidents/{incident}/observations/bulk', [ObservationController::class, 'bulk'])->name('api.observations.bulk');
    Route::get('/incidents/{incident}/observations/{observation}', [ObservationController::class, 'show'])->name('api.observations.show');
    Route::post('/incidents/{incident}/observations/{observation}/retraction', [ObservationRetractionController::class, 'store'])->name('api.observations.retract');
    Route::get('/incidents/{incident}/clock-skew-corrections', [ClockSkewCorrectionController::class, 'index'])->name('api.clock-skew.index');
    Route::post('/incidents/{incident}/clock-skew-corrections', [ClockSkewCorrectionController::class, 'store'])->name('api.clock-skew.store');
    Route::patch('/incidents/{incident}/clock-skew-corrections/{correction}', [ClockSkewCorrectionController::class, 'update'])->whereUuid('correction')->name('api.clock-skew.update');
    Route::delete('/incidents/{incident}/clock-skew-corrections/{correction}', [ClockSkewCorrectionController::class, 'destroy'])->whereUuid('correction')->name('api.clock-skew.destroy');
    Route::get('/incidents/{incident}/actions', [ActionController::class, 'index'])->name('api.actions.index');
    Route::post('/incidents/{incident}/actions', [ActionController::class, 'store'])->name('api.actions.store');
    Route::get('/incidents/{incident}/actions/{action}', [ActionController::class, 'show'])->name('api.actions.show');
    Route::get('/incidents/{incident}/actions/{action}/revisions', [ActionController::class, 'revisions'])->name('api.actions.revisions');
    Route::patch('/incidents/{incident}/actions/{action}', [ActionController::class, 'update'])->name('api.actions.update');
    Route::get('/incidents/{incident}/timeline', TimelineController::class)->name('api.timeline');
    Route::post('/incidents/{incident}/evidence/{evidence}/complete', [EvidenceController::class, 'complete'])->name('api.evidence.complete');

    Route::get('/incidents/{incident}/assertions', [AssertionController::class, 'index'])->name('api.assertions.index');
    Route::post('/incidents/{incident}/assertions', [AssertionController::class, 'store'])->name('api.assertions.store');
    Route::get('/incidents/{incident}/assertions/{assertion}', [AssertionController::class, 'show'])->name('api.assertions.show');
    Route::patch('/incidents/{incident}/assertions/{assertion}', [AssertionController::class, 'update'])->name('api.assertions.update');
    Route::get('/incidents/{incident}/assertions/{assertion}/revisions', [AssertionController::class, 'revisions'])->name('api.assertions.revisions');
    Route::post('/incidents/{incident}/assertions/{assertion}/withdraw', [AssertionController::class, 'withdraw'])->name('api.assertions.withdraw');
    Route::post('/incidents/{incident}/assertions/{assertion}/assessments', [AssertionController::class, 'assess'])->name('api.assertions.assess');
    Route::get('/incidents/{incident}/assertions/{assertion}/reviews', [ReviewController::class, 'index'])->name('api.assertions.reviews');
    Route::post('/incidents/{incident}/assertions/{assertion}/reviews', [ReviewController::class, 'store'])->name('api.assertions.review');
    Route::get('/incidents/{incident}/review-queue', [ReviewController::class, 'queue'])->name('api.review-queue');
    Route::get('/incidents/{incident}/redaction-reviews', [RedactionReviewController::class, 'index'])->name('api.redactions.index');
    Route::post('/incidents/{incident}/redaction-reviews/{review}/clear', [RedactionReviewController::class, 'clear'])->whereUuid('review')->name('api.redactions.clear');

    Route::get('/incidents/{incident}/vulnerability-instances', [VulnerabilityInstanceController::class, 'index'])->name('api.vulnerability-instances.index');
    Route::post('/incidents/{incident}/vulnerability-instances', [VulnerabilityInstanceController::class, 'store'])->name('api.vulnerability-instances.store');
    Route::get('/incidents/{incident}/vulnerability-instances/{instance}', [VulnerabilityInstanceController::class, 'show'])->name('api.vulnerability-instances.show');

    Route::get('/incidents/{incident}/investigations', [InvestigationController::class, 'index'])->name('api.investigations.index');
    Route::post('/incidents/{incident}/investigations', [InvestigationController::class, 'store'])->name('api.investigations.store');
    Route::get('/incidents/{incident}/investigations/{investigation}', [InvestigationController::class, 'show'])->name('api.investigations.show');
    Route::get('/incidents/{incident}/investigations/{investigation}/briefing', [InvestigationController::class, 'briefing'])->name('api.investigations.briefing');
    Route::get('/incidents/{incident}/investigations/{investigation}/revisions', [InvestigationController::class, 'revisions'])->name('api.investigations.revisions');
    Route::patch('/incidents/{incident}/investigations/{investigation}', [InvestigationController::class, 'update'])->name('api.investigations.update');
    Route::post('/incidents/{incident}/investigations/{investigation}/links', [InvestigationController::class, 'link'])->name('api.investigations.link');
    Route::get('/incidents/{incident}/report', [ReportController::class, 'show'])->name('api.report');
    Route::get('/incidents/{incident}/reports', [ReportController::class, 'index'])->name('api.reports.index');
    Route::post('/incidents/{incident}/reports', [ReportController::class, 'publish'])->name('api.reports.publish');
    Route::get('/incidents/{incident}/reports/{report}', [ReportController::class, 'get'])->name('api.reports.get');

    Route::post('/incidents/{incident}/investigations/{investigation}/questions', [InvestigationController::class, 'raise'])->name('api.investigations.questions.raise');
    Route::patch('/incidents/{incident}/investigations/{investigation}/questions/{question}', [InvestigationController::class, 'settle'])->whereUuid('question')->name('api.investigations.questions.settle');
});
