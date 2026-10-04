<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuBannerRequest;
use App\Http\Resources\BannerResource;
use App\Models\Banner;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class BannerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $page = Banner::orderBy('thu_tu')->orderBy('id')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'message' => 'Danh sách Banner.', 'data' => [
            'items' => BannerResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(Banner::findOrFail($id), 'Thông tin Banner.');
    }

    public function store(LuuBannerRequest $request): JsonResponse
    {
        return $this->save($request, new Banner, 201);
    }

    public function update(LuuBannerRequest $request, string $id): JsonResponse
    {
        return $this->save($request, Banner::findOrFail($id));
    }

    private function save(LuuBannerRequest $request, Banner $banner, int $status = 200): JsonResponse
    {
        $data = $request->safe()->except('hinh_anh');
        $newPath = null;
        if ($request->hasFile('hinh_anh')) {
            $newPath = $request->file('hinh_anh')->store('banners', 'public');
            if (! $newPath) {
                throw ValidationException::withMessages(['hinh_anh' => 'Không lưu được ảnh. Vui lòng thử lại.']);
            }
            $data['hinh_anh'] = $newPath;
        }

        try {
            $banner->fill($data)->save();
        } catch (Throwable $exception) {
            // Only clean up the new file created by this failed request, never an old image.
            if ($newPath) {
                Storage::disk('public')->delete($newPath);
            }
            throw $exception;
        }

        return $this->response($banner->refresh(), $status === 201 ? 'Thêm Banner thành công.' : 'Cập nhật Banner thành công.', $status);
    }

    private function response(Banner $banner, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new BannerResource($banner)], $status);
    }
}
