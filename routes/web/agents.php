<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Settings\AgentsController;
use Illuminate\Support\Facades\Route;

Route::get('/settings/agents', AgentsController::class)->name('settings.agents');
