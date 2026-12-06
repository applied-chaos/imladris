<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Imports\ImportListController;
use App\Http\Controllers\Web\Imports\ImportShowController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/imports', ImportListController::class)->name('incidents.imports');
    Route::get('/imports/{import}', ImportShowController::class)->where(['import' => 'IM-\d+'])->name('incidents.imports.show');
});
