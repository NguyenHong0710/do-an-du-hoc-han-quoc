<?php
namespace App\Support\HpAi;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;

final class Traffic
{
    public static function limit(string $key, int $max, int $seconds): void
    {
        $cache = Cache::store(config('hp_ai.cache_store', 'file'));
        $lock = $cache->lock('hp-ai:rate-lock:'.hash('sha256', $key), 5);
        if (!$lock->get()) throw new AiUnavailable('HP đang xử lý yêu cầu. Bạn vui lòng thử lại sau ít giây.', 429, 'busy');
        try {
            $limiter = new RateLimiter($cache);
            if ($limiter->tooManyAttempts('hp-ai:'.$key, $max)) {
                throw new AiUnavailable('Bạn vui lòng chờ một chút rồi thử lại, hoặc để lại yêu cầu cho nhân viên HP.', 429, 'rate_limit');
            }
            $limiter->hit('hp-ai:'.$key, $seconds);
        } finally { $lock->release(); }
    }

    public static function ip(string $ip): string
    {
        return hash_hmac('sha256', $ip, (string) config('app.key'));
    }
}
