<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use App\Http\Controllers\OidcLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');

Route::get('/login', [OidcLoginController::class, 'show'])->name('login');
Route::get('/auth/oidc/redirect', [OidcLoginController::class, 'redirect'])->name('oidc.redirect');
Route::get('/auth/oidc/callback', [OidcLoginController::class, 'callback'])->name('oidc.callback');
Route::post('/logout', [OidcLoginController::class, 'logout'])->name('logout');
