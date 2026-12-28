<?php

use App\Http\Controllers\Api\InternalFoSyncController;
use App\Http\Middleware\VerifyInternalToken;
use Illuminate\Support\Facades\Route;

Route::middleware([VerifyInternalToken::class])
    ->prefix('internal')
    ->name('api.internal.')
    ->group(function () {
        Route::post('/fo/sync', [InternalFoSyncController::class, 'sync'])->name('fo.sync');
    });
