<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use PHPOpenSourceSaver\JWTAuth\Http\Parser\AuthHeaders;
use PHPOpenSourceSaver\JWTAuth\Providers\Storage\Illuminate as JwtStorage;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(JwtStorage::class, fn () => (new JwtStorage(
            Cache::store(config('jwt.cache_store')),
        ))->setLaravelVersion($this->app->version()));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('dang-ky', fn (Request $request) => Limit::perMinute(5)
            ->by('dang-ky:'.$request->ip())
            ->response(fn (Request $request, array $headers) => response()->json([
                'success' => false,
                'message' => 'Quá nhiều lần đăng ký. Vui lòng thử lại sau.',
                'errors' => null,
            ], 429, $headers)));

        RateLimiter::for('dang-nhap', function (Request $request) {
            $email = $request->input('email');
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';

            return [
                Limit::perMinute(30)->by('ip:'.$request->ip()),
                Limit::perMinute(5)->by('email:'.hash('sha256', $email).'|'.$request->ip()),
            ];
        });

        // Accept tokens only in Authorization: Bearer, never in URLs or request bodies.
        $this->app['tymon.jwt.parser']->setChain([new AuthHeaders]);
    }
}
