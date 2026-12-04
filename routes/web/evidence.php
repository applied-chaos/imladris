<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Evidence\EvidenceDetailController;
use App\Http\Controllers\Web\Evidence\EvidenceListController;
use App\Http\Controllers\Web\Evidence\EvidenceNewController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}/evidence')->where(['code' => 'INC-\d+', 'evidence' => 'EV-\d+'])->group(function (): void {
    Route::get('/', EvidenceListController::class)->name('evidence.index');
    Route::get('/new', EvidenceNewController::class)->name('evidence.new');
    Route::get('/{evidence}', EvidenceDetailController::class)->name('evidence.show');
});
