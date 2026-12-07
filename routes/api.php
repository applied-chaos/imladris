<?php

declare(strict_types=1);

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AgentTokenController;
use App\Http\Controllers\AllowlistController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\BulkController;
use App\Http\Controllers\BundleExportController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClockSkewController;
use App\Http\Controllers\CourseOfActionCitationController;
use App\Http\Controllers\CourseOfActionController;
use App\Http\Controllers\EventCitationController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\EvidenceController;
use App\Http\Controllers\EvidenceUploadController;
use App\Http\Controllers\FilterFieldsController;
use App\Http\Controllers\FindingCitationController;
use App\Http\Controllers\FindingController;
use App\Http\Controllers\GraphController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\IncidentStatusController;
use App\Http\Controllers\IndicatorCitationController;
use App\Http\Controllers\IndicatorController;
use App\Http\Controllers\MarkdownPreviewController;
use App\Http\Controllers\MarkingsController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MergeController;
use App\Http\Controllers\NvdController;
use App\Http\Controllers\ObservationCitationController;
use App\Http\Controllers\ObservationController;
use App\Http\Controllers\PrincipalDirectoryController;
use App\Http\Controllers\RecordListController;
use App\Http\Controllers\ReferenceDataController;
use App\Http\Controllers\ReferenceImportController;
use App\Http\Controllers\ReferenceLinkController;
use App\Http\Controllers\ReferenceProposalController;
use App\Http\Controllers\RelationshipController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReportExportController;
use App\Http\Controllers\RetentionController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\ReviewTotalController;
use App\Http\Controllers\RevokeTokenController;
use App\Http\Controllers\SavedFilterController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\StixExportController;
use App\Http\Controllers\TagAdminController;
use App\Http\Controllers\TagController;
use App\Http\Controllers\TimelineController;
use App\Http\Controllers\TimelineExportController;
use App\Http\Controllers\UploadPolicyController;
use App\Http\Controllers\VerdictController;
use App\Http\Controllers\WhoAmIController;
use App\Http\Middleware\RejectWritesToClosedIncident;
use App\Http\Requests\ReferenceRef;
use App\Tags\Taggable;
use Illuminate\Support\Facades\Route;

Route::middleware(['principal', 'authorise'])->group(function (): void {
    Route::get('/me', WhoAmIController::class)->name('api.me');
    Route::get('/review-count', ReviewTotalController::class)->name('api.review-count');
    Route::post('/markdown/preview', MarkdownPreviewController::class)->name('api.markdown.preview');
    Route::get('/principals', PrincipalDirectoryController::class)->name('api.principals');
    Route::delete('/token', RevokeTokenController::class)->name('api.token.revoke');

    Route::get('/account', [AccountController::class, 'show'])->name('api.account.show');
    Route::patch('/account', [AccountController::class, 'update'])->name('api.account.update');
    Route::post('/account/avatar', [AccountController::class, 'upload'])->name('api.account.avatar.upload');
    Route::delete('/account/avatar', [AccountController::class, 'removeUpload'])->name('api.account.avatar.remove');
    Route::get('/settings', [SettingsController::class, 'show'])->name('api.settings.show');
    Route::patch('/settings', [SettingsController::class, 'update'])->name('api.settings.update');
    Route::get('/categories', [CategoryController::class, 'index'])->name('api.categories.index');
    Route::get('/settings/categories', [CategoryController::class, 'manage'])->name('api.settings.categories.index');
    Route::post('/settings/categories', [CategoryController::class, 'store'])->name('api.settings.categories.store');
    Route::patch('/settings/categories/{category}', [CategoryController::class, 'update'])->whereUuid('category')->name('api.settings.categories.update');
    Route::get('/settings/allowlist', [AllowlistController::class, 'index'])->name('api.allowlist.index');
    Route::post('/settings/allowlist', [AllowlistController::class, 'store'])->name('api.allowlist.store');
    Route::patch('/settings/allowlist/{entry}', [AllowlistController::class, 'update'])->whereUuid('entry')->name('api.allowlist.update');
    Route::get('/settings/tags', [TagAdminController::class, 'index'])->name('api.settings.tags.index');
    Route::post('/settings/tags', [TagAdminController::class, 'store'])->name('api.settings.tags.store');
    Route::patch('/settings/tags/{name}', [TagAdminController::class, 'update'])->where('name', '[a-z0-9:-]{1,50}')->name('api.settings.tags.update');
    Route::delete('/settings/allowlist/{entry}', [AllowlistController::class, 'destroy'])->whereUuid('entry')->name('api.allowlist.destroy');

    Route::prefix('/admin/retention')->where(['code' => 'INC-\d+'])->group(function (): void {
        Route::get('/', [RetentionController::class, 'index'])->name('api.retention.index');
        Route::put('/default', [RetentionController::class, 'setDefault'])->name('api.retention.default');
        Route::put('/incidents/{code}', [RetentionController::class, 'change'])->name('api.retention.change');
        Route::get('/incidents/{code}/purge', [RetentionController::class, 'preview'])->name('api.retention.preview');
        Route::post('/incidents/{code}/purge', [RetentionController::class, 'purge'])->name('api.retention.purge');
        Route::get('/tombstones/{code}', [RetentionController::class, 'tombstone'])->name('api.retention.tombstone');
    });

    Route::get('/import-bundle/schema', [ImportController::class, 'schema'])->name('api.imports.schema');
    Route::get('/evidence/upload-policy', UploadPolicyController::class)->name('api.evidence.upload-policy');

    Route::get('/incidents', [IncidentController::class, 'index'])->name('api.incidents.index');
    Route::post('/incidents', [IncidentController::class, 'store'])->name('api.incidents.store');

    $ref = ['ref' => ReferenceRef::ROUTE];
    Route::get('/reference-data', [ReferenceDataController::class, 'index'])->name('api.reference.index');
    Route::post('/reference-data', [ReferenceDataController::class, 'store'])->name('api.reference.store');
    Route::get('/reference-data/{ref}', [ReferenceDataController::class, 'show'])->where($ref)->name('api.reference.show');
    Route::patch('/reference-data/{ref}', [ReferenceDataController::class, 'update'])->where($ref)->name('api.reference.update');

    Route::post('/reference-data/{ref}/relations', [ReferenceDataController::class, 'relate'])->where($ref)->name('api.reference.relate');
    Route::get('/reference-data/nvd/status', [NvdController::class, 'status'])->name('api.reference.nvd.status');
    Route::post('/reference-data/nvd/refresh', [NvdController::class, 'refresh'])->name('api.reference.nvd.refresh');
    Route::post('/reference-data/nvd/imports', [NvdController::class, 'import'])->name('api.reference.nvd.imports');
    Route::post('/reference-data/imports', [ReferenceImportController::class, 'store'])->name('api.reference.imports.store');
    Route::get('/reference-data/imports/{id}', [ReferenceImportController::class, 'show'])->whereUuid('id')->name('api.reference.imports.show');
    Route::get('/reference-data/proposals', [ReferenceProposalController::class, 'index'])->name('api.reference.proposals.index');
    Route::post('/reference-data/proposals', [ReferenceProposalController::class, 'store'])->name('api.reference.proposals.store');
    Route::post('/reference-data/proposals/{id}/accept', [ReferenceProposalController::class, 'accept'])->whereUuid('id')->name('api.reference.proposals.accept');
    Route::post('/reference-data/proposals/{id}/reject', [ReferenceProposalController::class, 'reject'])->whereUuid('id')->name('api.reference.proposals.reject');

    Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->middleware(RejectWritesToClosedIncident::class)->group(function (): void {
        Route::get('/', [IncidentController::class, 'show'])->name('api.incidents.show');
        Route::post('/status', [IncidentStatusController::class, 'update'])->withoutMiddleware(RejectWritesToClosedIncident::class)->name('api.incidents.status');
        Route::patch('/', [IncidentController::class, 'update'])->name('api.incidents.update');
        Route::get('/audit', [AuditController::class, 'index'])->name('api.incidents.audit');
        Route::get('/search', SearchController::class)->name('api.incidents.search');
        Route::get('/records', RecordListController::class)->name('api.records.index');
        Route::get('/graph', GraphController::class)->name('api.incidents.graph');
        Route::get('/tags', [TagController::class, 'index'])->name('api.tags.index');
        Route::post('/tags', [TagController::class, 'store'])->name('api.tags.store');
        Route::get('/tags/{name}', [TagController::class, 'show'])->where('name', '[a-z0-9:-]{1,50}')->name('api.tags.show');
        Route::patch('/tags/{name}', [TagController::class, 'update'])->where('name', '[a-z0-9:-]{1,50}')->name('api.tags.update');
        Route::delete('/tags/{name}', [TagController::class, 'destroy'])->where('name', '[a-z0-9:-]{1,50}')->name('api.tags.destroy');
        Route::post('/bulk/tags', [BulkController::class, 'tags'])->name('api.bulk.tags');
        Route::post('/bulk/category', [BulkController::class, 'category'])->name('api.bulk.category');
        foreach (Taggable::cases() as $taggable) {
            $segment = $taggable->segment();
            $name = 'api.'.str_replace('_', '-', $taggable->segment()).'.tags';
            Route::post("/{$segment}/{record}/tags", [TagController::class, 'tag'])->defaults('taggable', $taggable->value)->where('record', $taggable->codePattern())->name("{$name}.store");
            Route::delete("/{$segment}/{record}/tags/{name}", [TagController::class, 'untag'])->defaults('taggable', $taggable->value)->where(['record' => $taggable->codePattern(), 'name' => '[a-z0-9:-]{1,50}'])->name("{$name}.destroy");
        }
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
            Route::get('/{evidence}/cited-by', [EvidenceController::class, 'citedBy'])->name('api.evidence.cited-by');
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
            Route::post('/{observation}/citations', [ObservationCitationController::class, 'cite'])->name('api.observations.citations.store');
            Route::delete('/{observation}/citations/{citation}', [ObservationCitationController::class, 'uncite'])->whereUuid('citation')->name('api.observations.citations.destroy');
            Route::get('/{observation}/merge-preview', [MergeController::class, 'preview'])->name('api.observations.merge.preview');
            Route::post('/{observation}/merge', [MergeController::class, 'store'])->name('api.observations.merge.store');
            Route::get('/{observation}/merges', [MergeController::class, 'index'])->name('api.observations.merges');
        });
        Route::post('/observations/{observation}/verdicts', [VerdictController::class, 'store'])->where('observation', '[A-Z]{2}-\d+')->name('api.verdicts.store');
        Route::prefix('/verdicts')->where(['claim' => 'VD-\d+'])->group(function (): void {
            Route::get('/', [VerdictController::class, 'index'])->name('api.verdicts.index');
            Route::get('/{claim}', [VerdictController::class, 'show'])->name('api.verdicts.show');
            Route::delete('/{claim}', [VerdictController::class, 'destroy'])->name('api.verdicts.destroy');
            Route::post('/{claim}/citations', [VerdictController::class, 'cite'])->name('api.verdicts.citations.store');
            Route::delete('/{claim}/citations/{citation}', [VerdictController::class, 'uncite'])->whereUuid('citation')->name('api.verdicts.citations.destroy');
        });
        Route::prefix('/reference-links')->where(['claim' => 'LK-\d+'])->group(function (): void {
            Route::get('/', [ReferenceLinkController::class, 'index'])->name('api.reference-links.index');
            Route::post('/', [ReferenceLinkController::class, 'store'])->name('api.reference-links.store');
            Route::delete('/{claim}', [ReferenceLinkController::class, 'destroy'])->name('api.reference-links.destroy');
            Route::post('/{claim}/citations', [ReferenceLinkController::class, 'cite'])->name('api.reference-links.citations.store');
            Route::delete('/{claim}/citations/{citation}', [ReferenceLinkController::class, 'uncite'])->whereUuid('citation')->name('api.reference-links.citations.destroy');
        });
        Route::get('/relationship-types', [RelationshipController::class, 'types'])->name('api.relationships.types');
        Route::prefix('/relationships')->where(['claim' => 'RL-\d+'])->group(function (): void {
            Route::get('/', [RelationshipController::class, 'index'])->name('api.relationships.index');
            Route::post('/', [RelationshipController::class, 'store'])->name('api.relationships.store');
            Route::get('/{claim}', [RelationshipController::class, 'show'])->name('api.relationships.show');
            Route::delete('/{claim}', [RelationshipController::class, 'destroy'])->name('api.relationships.destroy');
            Route::post('/{claim}/citations', [RelationshipController::class, 'cite'])->name('api.relationships.citations.store');
            Route::delete('/{claim}/citations/{citation}', [RelationshipController::class, 'uncite'])->whereUuid('citation')->name('api.relationships.citations.destroy');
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

        Route::prefix('/imports')->where(['import' => 'IM-\d+'])->group(function (): void {
            Route::get('/', [ImportController::class, 'index'])->name('api.imports.index');
            Route::post('/', [ImportController::class, 'store'])->name('api.imports.store');
            Route::get('/{import}', [ImportController::class, 'show'])->name('api.imports.show');
            Route::get('/{import}/records', [ImportController::class, 'records'])->name('api.imports.records');
            Route::get('/{import}/rollback-preview', [ImportController::class, 'preview'])->name('api.imports.rollback-preview');
            Route::post('/{import}/rollback', [ImportController::class, 'rollback'])->name('api.imports.rollback');
            Route::post('/{import}/records/{record}/restore', [ImportController::class, 'restore'])->where('record', '[A-Z]{2,3}-\d+')->name('api.imports.restore');
            Route::post('/{import}/accept', [ImportController::class, 'accept'])->name('api.imports.accept');
            Route::get('/{import}/accept', [ImportController::class, 'acceptStatus'])->name('api.imports.accept-status');
        });

        Route::prefix('/review')->where(['claim' => '[A-Z]+-\d+'])->group(function (): void {
            Route::get('/', [ReviewController::class, 'index'])->name('api.review.index');
            Route::post('/accept', [ReviewController::class, 'acceptMany'])->name('api.review.accept-many');
            Route::get('/{claim}', [ReviewController::class, 'show'])->name('api.review.show');
            Route::post('/{claim}/accept', [ReviewController::class, 'accept'])->name('api.review.accept');
            Route::post('/{claim}/reject', [ReviewController::class, 'reject'])->name('api.review.reject');
        });

        Route::put('/records/{record}/markings', [MarkingsController::class, 'update'])->where('record', '[A-Z]{2,3}-\d+')->name('api.records.markings');

        Route::prefix('/events')->where(['event' => 'EVT-\d+'])->group(function (): void {
            Route::post('/', [EventController::class, 'store'])->name('api.events.store');
            Route::get('/{event}', [EventController::class, 'show'])->name('api.events.show');
            Route::patch('/{event}', [EventController::class, 'update'])->name('api.events.update');
            Route::get('/{event}/history', [EventController::class, 'history'])->name('api.events.history');
            Route::delete('/{event}', [EventController::class, 'destroy'])->name('api.events.destroy');
            Route::post('/{event}/citations', [EventCitationController::class, 'cite'])->name('api.events.citations.store');
            Route::delete('/{event}/citations/{citation}', [EventCitationController::class, 'uncite'])->whereUuid('citation')->name('api.events.citations.destroy');
        });
        Route::prefix('/actions')->where(['action' => 'CA-\d+'])->group(function (): void {
            Route::get('/', [CourseOfActionController::class, 'index'])->name('api.actions.index');
            Route::post('/', [CourseOfActionController::class, 'store'])->name('api.actions.store');
            Route::get('/{action}', [CourseOfActionController::class, 'show'])->name('api.actions.show');
            Route::patch('/{action}', [CourseOfActionController::class, 'update'])->name('api.actions.update');
            Route::delete('/{action}', [CourseOfActionController::class, 'destroy'])->name('api.actions.destroy');
            Route::post('/{action}/citations', [CourseOfActionCitationController::class, 'cite'])->name('api.actions.citations.store');
            Route::delete('/{action}/citations/{citation}', [CourseOfActionCitationController::class, 'uncite'])->whereUuid('citation')->name('api.actions.citations.destroy');
        });
        Route::prefix('/indicators')->where(['indicator' => 'IN-\d+'])->group(function (): void {
            Route::get('/', [IndicatorController::class, 'index'])->name('api.indicators.index');
            Route::post('/', [IndicatorController::class, 'store'])->name('api.indicators.store');
            Route::get('/{indicator}', [IndicatorController::class, 'show'])->name('api.indicators.show');
            Route::patch('/{indicator}', [IndicatorController::class, 'update'])->name('api.indicators.update');
            Route::delete('/{indicator}', [IndicatorController::class, 'destroy'])->name('api.indicators.destroy');
            Route::post('/{indicator}/citations', [IndicatorCitationController::class, 'cite'])->name('api.indicators.citations.store');
            Route::delete('/{indicator}/citations/{citation}', [IndicatorCitationController::class, 'uncite'])->whereUuid('citation')->name('api.indicators.citations.destroy');
        });
        Route::get('/clock-skews', [ClockSkewController::class, 'index'])->name('api.clock-skews.index');
        Route::prefix('/hosts/{host}/clock-skew')->where(['host' => 'HO-\d+'])->group(function (): void {
            Route::get('/', [ClockSkewController::class, 'show'])->name('api.clock-skew.show');
            Route::put('/', [ClockSkewController::class, 'update'])->name('api.clock-skew.update');
            Route::delete('/', [ClockSkewController::class, 'destroy'])->name('api.clock-skew.destroy');
        });
        Route::prefix('/filters')->group(function (): void {
            Route::get('/', [SavedFilterController::class, 'index'])->name('api.filters.index');
            Route::get('/fields', FilterFieldsController::class)->name('api.filters.fields');
            Route::post('/', [SavedFilterController::class, 'store'])->name('api.filters.store');
            Route::put('/{filter}', [SavedFilterController::class, 'update'])->whereUuid('filter')->name('api.filters.update');
            Route::delete('/{filter}', [SavedFilterController::class, 'destroy'])->whereUuid('filter')->name('api.filters.destroy');
        });
        Route::prefix('/timeline')->group(function (): void {
            Route::get('/', [TimelineController::class, 'show'])->name('api.timeline.show');
            Route::get('/filters', [SavedFilterController::class, 'index'])->name('api.timeline.filters.index');
            Route::post('/filters', [SavedFilterController::class, 'store'])->name('api.timeline.filters.store');
            Route::put('/filters/{filter}', [SavedFilterController::class, 'update'])->whereUuid('filter')->name('api.timeline.filters.update');
            Route::delete('/filters/{filter}', [SavedFilterController::class, 'destroy'])->whereUuid('filter')->name('api.timeline.filters.destroy');
            Route::get('/exports', [TimelineExportController::class, 'index'])->name('api.timeline.exports.index');
            Route::post('/exports', [TimelineExportController::class, 'store'])->withoutMiddleware(RejectWritesToClosedIncident::class)->name('api.timeline.exports.store');
            Route::get('/exports/{export}', [TimelineExportController::class, 'show'])->whereUuid('export')->name('api.timeline.exports.show');
            Route::get('/exports/{export}/download', [TimelineExportController::class, 'download'])->whereUuid('export')->name('api.timeline.exports.download');
        });

        Route::prefix('/reports')->where(['report' => 'RP-\d+'])->withoutMiddleware(RejectWritesToClosedIncident::class)->group(function (): void {
            Route::get('/', [ReportController::class, 'index'])->name('api.reports.index');
            Route::post('/', [ReportController::class, 'store'])->name('api.reports.store');
            Route::post('/selection', [ReportController::class, 'selection'])->name('api.reports.selection');
            Route::get('/{report}', [ReportController::class, 'show'])->name('api.reports.show');
            Route::post('/{report}/approve', [ReportController::class, 'approve'])->name('api.reports.approve');
            Route::get('/{report}/exports', [ReportExportController::class, 'index'])->name('api.reports.exports.index');
            Route::post('/{report}/exports', [ReportExportController::class, 'store'])->name('api.reports.exports.store');
            Route::get('/{report}/exports/{export}', [ReportExportController::class, 'show'])->whereUuid('export')->name('api.reports.exports.show');
            Route::get('/{report}/exports/{export}/download', [ReportExportController::class, 'download'])->whereUuid('export')->name('api.reports.exports.download');
        });

        Route::prefix('/stix-exports')->withoutMiddleware(RejectWritesToClosedIncident::class)->group(function (): void {
            Route::get('/', [StixExportController::class, 'index'])->name('api.stix-exports.index');
            Route::post('/', [StixExportController::class, 'store'])->name('api.stix-exports.store');
            Route::get('/{export}', [StixExportController::class, 'show'])->whereUuid('export')->name('api.stix-exports.show');
            Route::get('/{export}/download', [StixExportController::class, 'download'])->whereUuid('export')->name('api.stix-exports.download');
        });

        Route::prefix('/bundle-exports')->withoutMiddleware(RejectWritesToClosedIncident::class)->group(function (): void {
            Route::get('/', [BundleExportController::class, 'index'])->name('api.bundle-exports.index');
            Route::post('/', [BundleExportController::class, 'store'])->name('api.bundle-exports.store');
            Route::get('/{export}', [BundleExportController::class, 'show'])->whereUuid('export')->name('api.bundle-exports.show');
            Route::get('/{export}/download', [BundleExportController::class, 'download'])->whereUuid('export')->name('api.bundle-exports.download');
        });

        Route::post('/merges/{merge}/reverse', [MergeController::class, 'reverse'])->whereUuid('merge')->name('api.merges.reverse');

        Route::get('/agent-tokens', [AgentTokenController::class, 'index'])->name('api.agent-tokens.index');
        Route::post('/agent-tokens', [AgentTokenController::class, 'store'])->name('api.agent-tokens.store');
        Route::delete('/agent-tokens/{id}', [AgentTokenController::class, 'destroy'])->withoutMiddleware(RejectWritesToClosedIncident::class)->name('api.agent-tokens.destroy');
    });
});
