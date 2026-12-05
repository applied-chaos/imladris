<?php

declare(strict_types=1);

use App\Http\Controllers\Web\Dev\DevLoginController;
use App\Http\Controllers\Web\Dev\DevSnapshotDeleteController;
use App\Http\Controllers\Web\Dev\DevSnapshotPinController;
use App\Http\Controllers\Web\Dev\DevSnapshotRestoreController;
use App\Http\Controllers\Web\Dev\DevSnapshotsPageController;
use App\Http\Controllers\Web\Dev\DevSnapshotTakeController;
use Illuminate\Support\Facades\Route;

Route::get('/dev/login/{username}', DevLoginController::class)->name('dev.login');

Route::middleware(['auth:web', 'authorise'])->prefix('/dev/snapshots')->whereNumber('snapshot')->group(function (): void {
    Route::get('/', DevSnapshotsPageController::class)->name('dev.snapshots');
    Route::post('/', DevSnapshotTakeController::class)->name('dev.snapshots.take');
    Route::post('/{snapshot}/restore', DevSnapshotRestoreController::class)->name('dev.snapshots.restore');
    Route::post('/{snapshot}/pin', DevSnapshotPinController::class)->name('dev.snapshots.pin');
    Route::delete('/{snapshot}', DevSnapshotDeleteController::class)->name('dev.snapshots.delete');
});
