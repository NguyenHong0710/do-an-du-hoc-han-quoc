<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class PhienJwt
{
    public static function hienTai(int|string $id): string
    {
        // A random version also rejects old tokens if this cache entry is lost.
        return Cache::store(config('jwt.cache_store'))->rememberForever(
            'jwt:phien:'.$id, fn () => (string) Str::uuid(),
        );
    }

    public static function thuHoi(int|string $id): void
    {
        if (! Cache::store(config('jwt.cache_store'))->forever('jwt:phien:'.$id, (string) Str::uuid())) {
            throw new \RuntimeException('Không thể thu hồi phiên đăng nhập.');
        }
    }
}
