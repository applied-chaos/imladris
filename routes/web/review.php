<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Review\ReviewQueueController;
use Illuminate\Support\Facades\Route;

Route::get('/incidents/{code}/review', ReviewQueueController::class)->where(['code' => 'INC-\d+'])->name('review.index');
