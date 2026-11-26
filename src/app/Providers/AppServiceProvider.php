<?php

namespace App\Providers;

use App\Services\Quiz\State\QuizStateStore;
use App\Services\Quiz\State\SessionQuizStateStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(QuizStateStore::class, SessionQuizStateStore::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());
    }
}
