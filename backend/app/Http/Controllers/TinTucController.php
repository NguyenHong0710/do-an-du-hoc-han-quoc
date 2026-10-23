<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuTinTucRequest;
use App\Http\Resources\TinTucResource;
use App\Models\TinTuc;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TinTucController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = TinTuc::with('danhMucTin');
        $filters = $request->validate(['trang_thai' => ['nullable', 'in:NHAP,CONG_KHAI,AN'], 'danh_muc_tin_id' => ['nullable', 'integer', 'exists:danh_muc_tin,id'], 'search' => ['nullable', 'string', 'max:255'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        if (! empty($filters['trang_thai'])) $query->where('trang_thai', $filters['trang_thai']);
        if (! empty($filters['danh_muc_tin_id'])) $query->where('danh_muc_tin_id', $filters['danh_muc_tin_id']);
        if (! empty($filters['search'])) {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($q) => $q->whereRaw("tieu_de LIKE ? ESCAPE '!'", [$search])->orWhereRaw("duong_dan LIKE ? ESCAPE '!'", [$search]));
        }
        $page = $query->orderByDesc('created_at')->orderByDesc('id')->paginate($filters['per_page'] ?? 15);
        return response()->json(['success' => true, 'message' => 'Danh sách tin tức.', 'data' => ['items' => TinTucResource::collection($page->getCollection())->resolve($request), 'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()]]]);
    }
    public function show(Request $request, string $id): JsonResponse { return $this->response(TinTuc::with('danhMucTin')->findOrFail($id)); }
    public function store(LuuTinTucRequest $request): JsonResponse { return $this->save($request, new TinTuc, 201); }
    public function update(LuuTinTucRequest $request, string $id): JsonResponse { return $this->save($request, TinTuc::findOrFail($id)); }
    public function destroy(string $id): JsonResponse { TinTuc::findOrFail($id)->delete(); return response()->json(['success' => true, 'message' => 'Xóa bài viết thành công.']); }

    private function save(LuuTinTucRequest $request, TinTuc $post, int $status = 200): JsonResponse
    {
        $post->fill($request->validated());
        if (! $post->exists) $post->nguoi_tao_id = $request->user()->id;
        $post->save();
        return $this->response($post->refresh()->load('danhMucTin'), $status === 201 ? 'Tạo bài viết thành công.' : 'Cập nhật bài viết thành công.', $status);
    }

    private function response(TinTuc $post, string $message = 'Thông tin bài viết.', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new TinTucResource($post)], $status);
    }
}
