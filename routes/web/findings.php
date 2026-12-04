<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Findings\FindingListController;
use App\Http\Controllers\Web\Findings\ShowController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}/findings')->where(['code' => 'INC-\d+', 'finding' => 'FD-\d+'])->group(function (): void {
    Route::get('/', FindingListController::class)->name('findings.index');
    Route::get('/{finding}', ShowController::class)->name('findings.show');
});
