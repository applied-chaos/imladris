<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Settings\SettingsController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', SettingsController::class)->name('settings');
