<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Review\IndexController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{code}/review', IndexController::class)->where(['code' => 'INC-\d+'])->name('review.index');
