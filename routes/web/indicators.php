<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Indicators\IndicatorFormController;
use App\Http\Controllers\Web\Indicators\IndicatorListController;
use App\Http\Controllers\Web\Indicators\IndicatorShowController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}/indicators')->where(['code' => 'INC-\d+', 'indicator' => 'IN-\d+'])->group(function (): void {
    Route::get('/', IndicatorListController::class)->name('indicators.index');
    Route::get('/new', [IndicatorFormController::class, 'create'])->name('indicators.create');
    Route::get('/{indicator}', IndicatorShowController::class)->name('indicators.show');
    Route::get('/{indicator}/edit', [IndicatorFormController::class, 'edit'])->name('indicators.edit');
});
