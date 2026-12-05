<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Account\AccountSettingsController;
use App\Http\Controllers\Web\Account\AvatarController;
use Illuminate\Support\Facades\Route;

Route::get('/account', AccountSettingsController::class)->name('account');
Route::get('/avatars/{principal}/{hash}', AvatarController::class)->whereUuid('principal')->where('hash', '[a-f0-9]{64}')->name('avatars.show');
