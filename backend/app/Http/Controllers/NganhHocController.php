<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuNganhHocRequest;
use App\Models\NganhHoc;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class NganhHocController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'trang_thai' => ['nullable', Rule::in(['HOAT_DONG', 'NGUNG_HOAT_DONG'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = NganhHoc::query();
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($query) => $query->whereRaw("ma_nganh LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("ten_nganh LIKE ? ESCAPE '!'", [$search]));
        }
        if ($filters['trang_thai'] ?? null) {
            $query->where('trang_thai', $filters['trang_thai']);
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15, ['id', 'ma_nganh', 'ten_nganh', 'mo_ta', 'trang_thai']);

        return response()->json(['success' => true, 'message' => 'Danh sách ngành học.', 'data' => [
            'items' => $page->items(),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(NganhHoc::findOrFail($id), 'Thông tin ngành học.');
    }

    public function store(LuuNganhHocRequest $request): JsonResponse
    {
        return $this->save($request, new NganhHoc, 201);
    }

    public function update(LuuNganhHocRequest $request, string $id): JsonResponse
    {
        return $this->save($request, NganhHoc::findOrFail($id), 200);
    }

    private function save(LuuNganhHocRequest $request, NganhHoc $industry, int $status): JsonResponse
    {
        try {
            $industry->fill($request->validated())->save();
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages([
                'ma_nganh' => 'Mã ngành học đã được sử dụng.',
            ]);
        }

        return $this->response($industry->refresh(), $status === 201 ? 'Thêm ngành học thành công.' : 'Cập nhật ngành học thành công.', $status);
    }

    private function response(NganhHoc $industry, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message,
            'data' => $industry->only(['id', 'ma_nganh', 'ten_nganh', 'mo_ta', 'trang_thai'])], $status);
    }
}
