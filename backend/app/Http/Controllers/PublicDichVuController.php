<?php

namespace App\Http\Controllers;

use App\Http\Resources\DichVuResource;
use App\Models\DichVu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicDichVuController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = DichVu::where('trang_thai', 'CONG_KHAI')->orderBy('thu_tu')->orderBy('id')->get();
        return response()->json(['success' => true, 'message' => 'Danh sách dịch vụ công khai.', 'data' => ['items' => DichVuResource::collection($items)->resolve($request)]]);
    }

    public function show(Request $request, string $duongDan): JsonResponse
    {
        $service = DichVu::where('duong_dan', $duongDan)->where('trang_thai', 'CONG_KHAI')->firstOrFail();
        return response()->json(['success' => true, 'message' => 'Chi tiết dịch vụ.', 'data' => new DichVuResource($service)]);
    }
}
