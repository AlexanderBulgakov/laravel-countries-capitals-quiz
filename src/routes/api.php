<?php

use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->group(function () {
        Route::post('/tokens', [TokenController::class, 'store'])
            ->name('tokens.store');

        Route::delete('/tokens/current', [TokenController::class, 'destroy'])
            ->name('tokens.destroy')
            ->middleware('auth:sanctum');

        Route::get('/me', [UserController::class, 'me'])
            ->name('user.me')
            ->middleware('auth:sanctum');
    });
