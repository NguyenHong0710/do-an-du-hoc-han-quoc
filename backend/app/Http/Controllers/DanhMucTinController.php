<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuDanhMucTinRequest;
use App\Http\Resources\DanhMucTinResource;
use App\Models\DanhMucTin;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DanhMucTinController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = DanhMucTin::orderBy('ten_danh_muc')->get();
        return response()->json(['success' => true, 'message' => 'Danh sách danh mục tin.', 'data' => ['items' => DanhMucTinResource::collection($items)->resolve($request)]]);
    }
    public function show(string $id): JsonResponse { return $this->response(DanhMucTin::findOrFail($id)); }
    public function store(LuuDanhMucTinRequest $request): JsonResponse { return $this->save($request, new DanhMucTin, 201); }
    public function update(LuuDanhMucTinRequest $request, string $id): JsonResponse { return $this->save($request, DanhMucTin::findOrFail($id)); }

    public function destroy(string $id): JsonResponse
    {
        $category = DanhMucTin::findOrFail($id);
        if ($category->tinTuc()->exists()) return response()->json(['success' => false, 'message' => 'Không thể xóa danh mục còn bài viết.'], 409);
        try { $category->delete(); } catch (QueryException) { return response()->json(['success' => false, 'message' => 'Không thể xóa danh mục đang được sử dụng.'], 409); }
        return response()->json(['success' => true, 'message' => 'Xóa danh mục tin thành công.']);
    }

    private function save(LuuDanhMucTinRequest $request, DanhMucTin $category, int $status = 200): JsonResponse
    {
        $category->fill($request->validated())->save();
        return $this->response($category->refresh(), $status === 201 ? 'Tạo danh mục tin thành công.' : 'Cập nhật danh mục tin thành công.', $status);
    }

    private function response(DanhMucTin $category, string $message = 'Thông tin danh mục tin.', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new DanhMucTinResource($category)], $status);
    }
}
