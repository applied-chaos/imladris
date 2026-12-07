<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Incidents\AgentTokensPageController;
use App\Http\Controllers\Web\Incidents\IncidentListController;
use App\Http\Controllers\Web\Incidents\MembersController;
use App\Http\Controllers\Web\Incidents\OverviewController;
use App\Http\Controllers\Web\Tags\IncidentTagsController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents', IncidentListController::class)->name('incidents.index');

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/', OverviewController::class)->name('incidents.show');
    Route::get('/members', MembersController::class)->name('incidents.members');
    Route::get('/agents', AgentTokensPageController::class)->name('incidents.agents');
    Route::get('/tags', IncidentTagsController::class)->name('incidents.tags');
});
