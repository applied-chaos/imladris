<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Settings\PurgesController;
use Illuminate\Support\Facades\Route;

Route::get('/settings/purges', PurgesController::class)->name('settings.purges');
