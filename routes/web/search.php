<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Search\SearchPageController;
use Illuminate\Support\Facades\Route;

Route::get('/search', SearchPageController::class)->name('search');
