<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class KiemTraNhanVienTuVan
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        // Read the current employee record on every request, including existing JWTs.
        abort_if($user->role === 'STAFF'
            && ! $user->nhanVien()->where('trang_thai', 'DANG_LAM')->exists(),
            403, 'Nhân viên không còn quyền xử lý tư vấn.');

        return $next($request);
    }
}
