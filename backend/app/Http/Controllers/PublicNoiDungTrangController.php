<?php

namespace App\Http\Controllers;

use App\Http\Resources\NoiDungTrangResource;
use App\Models\NoiDungTrang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicNoiDungTrangController extends Controller
{
    public function show(Request $request, string $maTrang): JsonResponse
    {
        $page = NoiDungTrang::where('ma_trang', strtoupper($maTrang))
            ->where('trang_thai', 'CONG_KHAI')->firstOrFail();

        return response()->json(['success' => true, 'message' => 'Nội dung trang.', 'data' => new NoiDungTrangResource($page)]);
    }
}
