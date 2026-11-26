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
        return TinTuc::with('danhMucTin')->where('trang_thai', 'CONG_KHAI')->whereNotNull('xuat_ban_luc')->where('xuat_ban_luc', '<=', now());
    }

    public function categories(Request $request): JsonResponse
    {
        $items = DanhMucTin::where('trang_thai', 'HOAT_DONG')->whereHas('tinTuc', fn ($q) => $q->where('trang_thai', 'CONG_KHAI')->whereNotNull('xuat_ban_luc')->where('xuat_ban_luc', '<=', now()))->orderBy('ten_danh_muc')->get();
        return response()->json(['success' => true, 'message' => 'Danh mục tin công khai.', 'data' => ['items' => DanhMucTinResource::collection($items)->resolve($request)]]);
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100'], 'danh_muc' => ['nullable', 'string', 'max:191']]);
        $query = $this->published();
        if ($request->filled('danh_muc')) $query->whereHas('danhMucTin', fn ($q) => $q->where('duong_dan', $request->input('danh_muc')));
        $query->orderByDesc('xuat_ban_luc')->orderByDesc('id');
        // Preserve the existing response for homepage consumers; news page opts into pagination.
        if (!$request->has('page') && !$request->has('per_page')) {
            return response()->json(['success' => true, 'message' => 'Danh sách tin tức công khai.', 'data' => ['items' => TinTucResource::collection($query->get())->resolve($request)]]);
        }
        $page = $query->paginate($request->integer('per_page', 9));
        return response()->json(['success' => true, 'message' => 'Danh sách tin tức công khai.', 'data' => [
            'items' => TinTucResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(Request $request, string $duongDan): JsonResponse
    {
        $post = $this->published()->where('duong_dan', $duongDan)->firstOrFail();
        $related = $this->published()->where('id', '!=', $post->id)->orderByDesc('xuat_ban_luc')->orderByDesc('id')->limit(3)->get();
        return response()->json(['success' => true, 'message' => 'Chi tiết tin tức.', 'data' => (new TinTucResource($post))->resolve($request),
            'related' => TinTucResource::collection($related)->resolve($request)]);
    }
}
