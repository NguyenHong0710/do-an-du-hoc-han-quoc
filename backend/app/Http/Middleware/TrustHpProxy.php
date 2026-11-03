<?php
namespace App\Http\Middleware;
use Closure;
use Illuminate\Http\Request;
class TrustHpProxy
{
    public function handle(Request $request, Closure $next)
    {
        // Never trust forwarded Host or client IP, or remote proxy addresses.
        Request::setTrustedProxies(
            config('hp_http.trust_loopback_proxy', false) ? ['127.0.0.1', '::1'] : [],
            Request::HEADER_X_FORWARDED_PROTO | Request::HEADER_X_FORWARDED_PORT
        );
        return $next($request);
    }
}
