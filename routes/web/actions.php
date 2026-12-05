<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Actions\ActionFormController;
use App\Http\Controllers\Web\Actions\ActionListController;
use App\Http\Controllers\Web\Actions\ActionShowController;
use Illuminate\Support\Facades\Route;

Route::prefix('/incidents/{code}/actions')->where(['code' => 'INC-\d+', 'action' => 'CA-\d+'])->group(function (): void {
    Route::get('/', ActionListController::class)->name('actions.index');
    Route::get('/new', [ActionFormController::class, 'create'])->name('actions.create');
    Route::get('/{action}', ActionShowController::class)->name('actions.show');
    Route::get('/{action}/edit', [ActionFormController::class, 'edit'])->name('actions.edit');
});
