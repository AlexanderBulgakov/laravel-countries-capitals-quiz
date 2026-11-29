<?php

namespace App\Providers;

use App\Services\Quiz\State\QuizStateStore;
use App\Services\Quiz\State\SessionQuizStateStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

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
        RateLimiter::for('api-tokens', function (Request $request) {
            return Limit::perMinute(5)->by(Str::lower($request->input('email')).'|'.$request->ip());
        });

        RateLimiter::for('quiz', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by($request->user('sanctum')?->id ?: $request->ip());
        });

        Model::preventSilentlyDiscardingAttributes(! app()->isProduction());
    }
}
