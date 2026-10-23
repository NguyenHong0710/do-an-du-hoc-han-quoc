<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuNoiDungTrangRequest;
use App\Http\Resources\NoiDungTrangResource;
use App\Models\NoiDungTrang;
use App\Support\CauTrucGioiThieu;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class NoiDungTrangController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $items = NoiDungTrang::orderBy('ma_trang')->get();

        return response()->json(['success' => true, 'message' => 'Danh sách nội dung trang.', 'data' => [
            'items' => NoiDungTrangResource::collection($items)->resolve($request),
        ]]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(NoiDungTrang::findOrFail($id));
    }

    public function showByCode(string $maTrang): JsonResponse
    {
        $page = NoiDungTrang::where('ma_trang', $maTrang)->first();

        // An explicit successful empty result is distinct from a missing API route.
        return response()->json([
            'success' => true,
            'message' => $page ? 'Thông tin nội dung trang.' : 'Chưa có nội dung trang.',
            'data' => $page ? new NoiDungTrangResource($page) : null,
        ]);
    }

    public function store(LuuNoiDungTrangRequest $request): JsonResponse
    {
        $page = new NoiDungTrang;
        $this->save($request, $page);

        return $this->response($page->refresh(), 'Tạo nội dung trang thành công.', 201);
    }

    public function update(LuuNoiDungTrangRequest $request, string $id): JsonResponse
    {
        $page = NoiDungTrang::findOrFail($id);
        $this->save($request, $page);

        return $this->response($page->refresh(), 'Cập nhật nội dung trang thành công.');
    }

    private function response(NoiDungTrang $page, string $message = 'Thông tin nội dung trang.', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new NoiDungTrangResource($page)], $status);
    }

    private function save(LuuNoiDungTrangRequest $request, NoiDungTrang $page): void
    {
        $data = $request->safe()->except(['nguoi_cap_nhat_id', 'tep_anh', 'anh_can_tai']);
        if ($page->exists) unset($data['ma_trang']);
        if (array_key_exists('noi_dung', $data)) $data['noi_dung'] ??= '';
        if (! $page->exists) $data['noi_dung'] ??= '';
        $newPaths = [];
        try {
            if (is_array($data['cau_truc'] ?? null)) {
                $data['cau_truc'] = CauTrucGioiThieu::images($data['cau_truc'], function ($image, $id) use ($request, &$newPaths) {
                    if ($request->hasFile('tep_anh.'.$id)) {
                        $path = $request->file('tep_anh.'.$id)->store('noi-dung/gioi-thieu', 'public');
                        if (! $path) throw ValidationException::withMessages(['tep_anh' => 'Không lưu được ảnh. Vui lòng thử lại.']);
                        $newPaths[] = $path;
                        $image['duong_dan'] = $path;
                    }
                    return $image;
                });
            }
            DB::transaction(function () use ($page, $data, $request) {
                $page->fill($data);
                $page->nguoi_cap_nhat_id = $request->user()->id;
                $page->save();
            });
        } catch (Throwable $error) {
            foreach ($newPaths as $path) Storage::disk('public')->delete($path);
            throw $error;
        }
        // Preserve old files, as Banner does. Removing an image only removes its reference.
    }
}
