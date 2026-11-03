<?php

namespace App\Support;

use Illuminate\Http\Request;

class XacThucSePay
{
    public static function configured(): bool
    {
        $method = config('payments.webhook_auth', 'hmac');
        if ($method === 'hmac') {
            return strlen((string) config('payments.webhook_secret')) >= 32;
        }
        // Compatibility for Test Mode only; enabling API Key must never weaken Live.
        return $method === 'api_key' && in_array(config('payments.mode'), ['sandbox', 'simulation'], true)
            && preg_match('/^[\x21-\x7E]{32,256}$/D', (string) config('payments.webhook_api_key')) === 1;
    }

    public static function verify(Request $request): void
    {
        abort_unless(self::configured(), 503, 'Chưa cấu hình bảo mật thanh toán.');
        if (config('payments.webhook_auth', 'hmac') === 'api_key') {
            $authorization = $request->header('Authorization', '');
            abort_unless(preg_match('/^Apikey ([\x21-\x7E]{32,256})$/Di', $authorization, $matches)
                && hash_equals((string) config('payments.webhook_api_key'), $matches[1]), 401);

            return;
        }
        $timestamp = $request->header('X-SePay-Timestamp', '');
        $signature = $request->header('X-SePay-Signature', '');
        abort_unless(preg_match('/^[0-9]{10}$/D', $timestamp) && abs(now()->timestamp - (int) $timestamp) <= 300, 401);
        $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$request->getContent(), config('payments.webhook_secret'));
        abort_unless(hash_equals($expected, $signature), 401);
    }
}
