<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuDichVuRequest;
use App\Http\Resources\DichVuResource;
use App\Models\DichVu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class DichVuController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['trang_thai' => ['nullable', 'in:NHAP,CONG_KHAI,AN'], 'search' => ['nullable', 'string', 'max:255'], 'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        $query = DichVu::query();
        if (! empty($filters['trang_thai'])) $query->where('trang_thai', $filters['trang_thai']);
        if (! empty($filters['search'])) {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($q) => $q->whereRaw("ten_dich_vu LIKE ? ESCAPE '!'", [$search])->orWhereRaw("duong_dan LIKE ? ESCAPE '!'", [$search]));
        }
        $page = $query->orderBy('thu_tu')->orderBy('id')->paginate($filters['per_page'] ?? 15);
        return response()->json(['success' => true, 'message' => 'Danh sách dịch vụ.', 'data' => [
            'items' => DichVuResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(string $id): JsonResponse { return $this->response(DichVu::findOrFail($id)); }
    public function store(LuuDichVuRequest $request): JsonResponse { return $this->save($request, new DichVu, 201); }
    public function update(LuuDichVuRequest $request, string $id): JsonResponse { return $this->save($request, DichVu::findOrFail($id)); }

    public function destroy(string $id): JsonResponse
    {
        DichVu::findOrFail($id)->delete();
        return response()->json(['success' => true, 'message' => 'Xóa dịch vụ thành công.']);
    }

    private function save(LuuDichVuRequest $request, DichVu $service, int $status = 200): JsonResponse
    {
        $data = $request->safe()->except(['hinh_anh', 'xoa_anh', 'tep_anh']);
        $newPaths = [];
        try {
            if ($request->hasFile('hinh_anh')) {
                $newPath = $request->file('hinh_anh')->store('dich-vu', 'public');
                if (! $newPath) {
                    throw ValidationException::withMessages(['hinh_anh' => 'Không lưu được ảnh. Vui lòng thử lại.']);
                }
                $newPaths[] = $newPath;
                $data['hinh_anh'] = $newPath;
            } elseif ($request->boolean('xoa_anh')) {
                $data['hinh_anh'] = null;
            }
            $inlinePaths = [];
            foreach ($request->file('tep_anh', []) as $key => $file) {
                $path = $file->store('dich-vu/noi-dung', 'public');
                if (!$path) throw ValidationException::withMessages(['tep_anh' => 'Không lưu được ảnh nội dung. Vui lòng thử lại.']);
                $newPaths[] = $path;
                $inlinePaths[$key] = $path;
            }
            if (isset($data['noi_dung'])) $data['noi_dung'] = \App\Support\AnhNoiDungDichVu::replacePending($data['noi_dung'], $inlinePaths);
            $service->fill($data)->saveOrFail();
        } catch (Throwable $exception) {
            foreach ($newPaths as $path) Storage::disk('public')->delete($path);
            throw $exception;
        }
        // Preserve older files: removing the association must not delete shared media.
        return $this->response($service->refresh(), $status === 201 ? 'Tạo dịch vụ thành công.' : 'Cập nhật dịch vụ thành công.', $status);
    }

    private function response(DichVu $service, string $message = 'Thông tin dịch vụ.', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new DichVuResource($service)], $status);
    }
}
