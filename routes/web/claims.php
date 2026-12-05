<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Claims\AddReferenceLinkController;
use App\Http\Controllers\Web\Claims\AddVerdictController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{code}/observations/{observation}/verdicts/new', AddVerdictController::class)
    ->where(['code' => 'INC-\d+', 'observation' => '[A-Z]{2}-\d+'])->name('verdicts.create');

Route::get('/incidents/{code}/observations/{observation}/reference-links/new', AddReferenceLinkController::class)
    ->where(['code' => 'INC-\d+', 'observation' => '[A-Z]{2}-\d+'])->name('reference-links.create');
