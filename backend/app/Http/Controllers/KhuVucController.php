<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuKhuVucRequest;
use App\Models\KhuVuc;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class KhuVucController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => 'Danh sách khu vực.',
            'data' => ['items' => KhuVuc::orderBy('ten_khu_vuc')->orderBy('id')
                ->get(['id', 'ma_khu_vuc', 'ten_khu_vuc', 'trang_thai'])],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(KhuVuc::findOrFail($id), 'Thông tin khu vực.');
    }

    public function store(LuuKhuVucRequest $request): JsonResponse
    {
        return $this->save($request, new KhuVuc, 201);
    }

    public function update(LuuKhuVucRequest $request, string $id): JsonResponse
    {
        return $this->save($request, KhuVuc::findOrFail($id), 200);
    }

    private function save(LuuKhuVucRequest $request, KhuVuc $region, int $status): JsonResponse
    {
        try {
            $region->fill($request->validated())->save();
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'ma_khu_vuc' => 'Mã hoặc tên khu vực đã được sử dụng. Vui lòng kiểm tra lại.',
                'ten_khu_vuc' => 'Mã hoặc tên khu vực đã được sử dụng. Vui lòng kiểm tra lại.',
            ]);
        }

        return $this->response($region->refresh(), $status === 201 ? 'Thêm khu vực thành công.' : 'Cập nhật khu vực thành công.', $status);
    }

    private function response(KhuVuc $region, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message,
            'data' => $region->only(['id', 'ma_khu_vuc', 'ten_khu_vuc', 'trang_thai'])], $status);
    }
}
