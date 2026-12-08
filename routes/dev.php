<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Dev\DevLoginController;
use Illuminate\Support\Facades\Route;

Route::get('/dev/login/{username}', DevLoginController::class)->name('dev.login');
