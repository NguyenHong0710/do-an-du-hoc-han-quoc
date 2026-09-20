<?php

namespace App\Providers;

use App\Models\NguoiDung;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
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

        // Locking an account also stops its previously issued tokens.
        Sanctum::authenticateAccessTokensUsing(function (PersonalAccessToken $token, bool $isValid) {
            return $isValid
                && $token->tokenable instanceof NguoiDung
                && $token->tokenable->trang_thai === 'HOAT_DONG';
        });
    }
}
