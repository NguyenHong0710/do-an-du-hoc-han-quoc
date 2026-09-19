<?php

namespace App\Http\Middleware;

use App\Models\NguoiDung;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class KiemTraVaiTro
{
    public function handle(Request $request, Closure $next, string ...$vaiTro): Response
    {
        // Routes must run auth:sanctum before checking roles.
        $nguoiDung = $request->user();

        if ($nguoiDung === null) {
            throw new AuthenticationException(guards: ['sanctum']);
        }

        if (! $nguoiDung instanceof NguoiDung || ! in_array($nguoiDung->role, $vaiTro, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Bạn không có quyền thực hiện thao tác này.',
                'errors' => null,
            ], 403);
        }

        return $next($request);
    }
}
