<?php

namespace App\Http\Controllers;

use App\Http\Resources\DanhMucTinResource;
use App\Http\Resources\TinTucResource;
use App\Models\DanhMucTin;
use App\Models\TinTuc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicTinTucController extends Controller
{
    private function published()
    {
        return TinTuc::with('danhMucTin')->where('trang_thai', 'CONG_KHAI')->whereNotNull('xuat_ban_luc')->where('xuat_ban_luc', '<=', now())
            ->whereHas('danhMucTin', fn ($query) => $query->where('trang_thai', 'HOAT_DONG'));
    }

    public function categories(Request $request): JsonResponse
    {
        $items = DanhMucTin::where('trang_thai', 'HOAT_DONG')->whereHas('tinTuc', fn ($q) => $q->where('trang_thai', 'CONG_KHAI')->whereNotNull('xuat_ban_luc')->where('xuat_ban_luc', '<=', now()))->orderBy('ten_danh_muc')->get();
        return response()->json(['success' => true, 'message' => 'Danh mục tin công khai.', 'data' => ['items' => DanhMucTinResource::collection($items)->resolve($request)]]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->published();
        if ($request->filled('danh_muc')) $query->whereHas('danhMucTin', fn ($q) => $q->where('duong_dan', $request->input('danh_muc')));
        $items = $query->orderByDesc('xuat_ban_luc')->orderByDesc('id')->get();
        return response()->json(['success' => true, 'message' => 'Danh sách tin tức công khai.', 'data' => ['items' => TinTucResource::collection($items)->resolve($request)]]);
    }

    public function show(Request $request, string $duongDan): JsonResponse
    {
        $post = $this->published()->where('duong_dan', $duongDan)->firstOrFail();
        return response()->json(['success' => true, 'message' => 'Chi tiết tin tức.', 'data' => new TinTucResource($post)]);
    }
}
