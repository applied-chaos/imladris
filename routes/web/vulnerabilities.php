<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Vulnerabilities\VulnerabilityCatalogueController;
use App\Http\Controllers\Web\Vulnerabilities\VulnerabilityPageController;
use Illuminate\Support\Facades\Route;

Route::get('/vulnerabilities', VulnerabilityCatalogueController::class)->name('vulnerabilities');
Route::get('/vulnerabilities/{vulnerability}', VulnerabilityPageController::class)->name('vulnerabilities.show');
