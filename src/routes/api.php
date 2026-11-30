<?php

use App\Http\Controllers\Api\V1\CountryController;
use App\Http\Controllers\Api\V1\LeaderboardController;
use App\Http\Controllers\Api\V1\QuizController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')
    ->name('api.v1.')
    ->group(function () {
        Route::post('/tokens', [TokenController::class, 'store'])
            ->middleware('throttle:api-tokens')
            ->name('tokens.store');

        Route::get('/countries/{country}', [CountryController::class, 'show'])
            ->whereNumber('country')
            ->name('countries.show');

        Route::get('/countries', [CountryController::class, 'index'])
            ->name('countries.index');

        Route::get('/leaderboard', [LeaderboardController::class, 'index'])
            ->name('leaderboard.index');

        Route::middleware('auth:sanctum')->group(function () {
            Route::delete('/tokens/current', [TokenController::class, 'destroy'])
                ->name('tokens.destroy');

            Route::get('/me', [UserController::class, 'me'])
                ->name('user.me');

            Route::prefix('quiz')->name('quiz.')->middleware('throttle:quiz')->group(function () {
                Route::post('/', [QuizController::class, 'store'])
                    ->name('store');

                Route::get('/', [QuizController::class, 'show'])
                    ->name('show');

                Route::post('/answer', [QuizController::class, 'answer'])
                    ->name('answer');

                Route::post('/lifelines/{lifeline}', [QuizController::class, 'lifeline'])
                    ->name('lifeline');
            });
        });
    });
