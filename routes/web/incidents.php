<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Incidents\IncidentTreeController;
use App\Http\Controllers\Web\Incidents\IncidentWorkspaceController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents', IncidentTreeController::class)->name('incidents');
Route::get('/incidents/{incident}', IncidentWorkspaceController::class)->name('incidents.show');
