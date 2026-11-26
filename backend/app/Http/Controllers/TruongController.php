<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuTruongRequest;
use App\Http\Resources\TruongResource;
use App\Models\Truong;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class TruongController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'khu_vuc_id' => ['nullable', 'integer', 'exists:khu_vuc,id'],
            'trang_thai' => ['nullable', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = Truong::with('khuVuc');
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($query) => $query->whereRaw("ten_truong LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("ma_truong LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("ten_tieng_han LIKE ? ESCAPE '!'", [$search]));
        }
        if ($filters['khu_vuc_id'] ?? null) {
            $query->where('khu_vuc_id', $filters['khu_vuc_id']);
        }
        if ($filters['trang_thai'] ?? null) {
            $query->where('trang_thai', $filters['trang_thai']);
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'message' => 'Danh sách trường.', 'data' => [
            'items' => TruongResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(Truong::findOrFail($id), 'Thông tin trường.');
    }

    public function store(LuuTruongRequest $request): JsonResponse
    {
        return $this->save($request, new Truong, 201);
    }

    public function update(LuuTruongRequest $request, string $id): JsonResponse
    {
        return $this->save($request, Truong::findOrFail($id), 200);
    }

    private function save(LuuTruongRequest $request, Truong $truong, int $status): JsonResponse
    {
        $data = $request->safe()->except('hinh_anh');
        if (array_key_exists('phan_loai_top',$data) && !\Illuminate\Support\Facades\Schema::hasColumn('truong','phan_loai_top')) {
            if ($data['phan_loai_top'] !== null) throw ValidationException::withMessages(['phan_loai_top'=>'Phân loại Top đang chờ triển khai cấu trúc dữ liệu.']);
            unset($data['phan_loai_top']);
        }
        $newPath = null;
        if ($request->hasFile('hinh_anh')) {
            $newPath = $request->file('hinh_anh')->store('truong', 'public');
            if (! $newPath) {
                throw ValidationException::withMessages(['hinh_anh' => 'Không lưu được ảnh. Vui lòng thử lại.']);
            }
            $data['hinh_anh'] = $newPath;
        }

        try {
            $truong->fill($data)->save();
        } catch (Throwable $exception) {
            // Clean up only this failed request's upload, never the previous image.
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            if ($exception instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['ma_truong' => 'Mã trường đã được sử dụng.']);
            }
            throw $exception;
        }

        return $this->response($truong->refresh(), $status === 201 ? 'Tạo trường thành công.' : 'Cập nhật trường thành công.', $status);
    }

    private function response(Truong $truong, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new TruongResource($truong->load('khuVuc'))], $status);
    }
}
