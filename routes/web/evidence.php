<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Evidence\EvidenceItemController;
use App\Http\Controllers\Web\Evidence\EvidenceListController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{incident}/evidence', EvidenceListController::class)->name('evidence');
Route::get('/incidents/{incident}/evidence/{evidence}', EvidenceItemController::class)->name('evidence.show');
