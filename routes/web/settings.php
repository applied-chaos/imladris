<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Settings\AllowlistController;
use Illuminate\Support\Facades\Route;

Route::redirect('/settings', '/settings/allowlist')->name('settings');
Route::get('/settings/allowlist', AllowlistController::class)->name('settings.allowlist');
