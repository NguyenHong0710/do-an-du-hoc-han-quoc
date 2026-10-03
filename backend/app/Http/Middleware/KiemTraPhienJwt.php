<?php

namespace App\Http\Middleware;

use App\Models\NguoiDung;
use App\Support\PhienJwt;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class KiemTraPhienJwt
{
    public function handle(Request $request, Closure $next): Response
    {
        $nguoiDung = $request->user();

        if (! $nguoiDung instanceof NguoiDung
            || $nguoiDung->trang_thai !== 'HOAT_DONG'
            || Auth::guard('api')->payload()->get('phien') !== PhienJwt::hienTai($nguoiDung->getKey())) {
            throw new AuthenticationException(guards: ['api']);
        }

        return $next($request);
    }
}
