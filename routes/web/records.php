<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Records\RecordListController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}')->where(['code' => 'INC-\d+'])->group(function (): void {
    Route::get('/records', RecordListController::class)->name('records.index');
});
