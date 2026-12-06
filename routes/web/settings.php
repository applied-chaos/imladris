<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Settings\AllowlistController;
use App\Http\Controllers\Web\Settings\CategoriesController;
use App\Http\Controllers\Web\Settings\SettingsController;
use App\Http\Controllers\Web\Settings\SystemTagsController;
use Illuminate\Support\Facades\Route;

Route::get('/settings', SettingsController::class)->name('settings');
Route::get('/settings/allowlist', AllowlistController::class)->name('settings.allowlist');
Route::get('/settings/categories', CategoriesController::class)->name('settings.categories');
Route::get('/settings/tags', SystemTagsController::class)->name('settings.tags');
