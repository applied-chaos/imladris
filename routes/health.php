<?php

declare(strict_types=1);

use App\Http\Controllers\HealthController;
use Illuminate\Support\Facades\Route;

// No session, cookie or CSRF middleware: the check must still answer when Valkey, which holds sessions, is down.
Route::get('/healthz', HealthController::class)->name('health');
