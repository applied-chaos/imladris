<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Observations\GraphPageController;
use App\Http\Controllers\Web\Observations\ObservationFormController;
use App\Http\Controllers\Web\Observations\ObservationListController;
use App\Http\Controllers\Web\Observations\ObservationMergeController;
use App\Http\Controllers\Web\Observations\ObservationShowController;
use App\Http\Controllers\Web\ReferenceData\ReferenceDataPageController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+', 'observation' => '[A-Z]{2}-\d+'])->group(function (): void {
    Route::get('/observations', ObservationListController::class)->name('observations.index');
    Route::get('/observations/new', [ObservationFormController::class, 'create'])->name('observations.create');
    Route::get('/observations/{observation}', ObservationShowController::class)->name('observations.show');
    Route::get('/observations/{observation}/verdicts/new', [ObservationFormController::class, 'verdict'])->name('observations.verdicts.create');
    Route::get('/observations/{observation}/merge', ObservationMergeController::class)->name('observations.merge');
    Route::get('/graph', GraphPageController::class)->name('graph');
});

Route::get('/reference-data', ReferenceDataPageController::class)->name('reference-data');
