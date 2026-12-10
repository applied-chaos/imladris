<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Entities\EntityPageController;
use App\Http\Controllers\Web\Entities\EntityRegistryController;
use Illuminate\Support\Facades\Route;

Route::get('/entities', EntityRegistryController::class)->name('entities');
Route::get('/entities/{entity}', EntityPageController::class)->name('entities.show');
