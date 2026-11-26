<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuTinTucRequest;
use App\Http\Resources\TinTucResource;
use App\Models\TinTuc;
use App\Models\DanhMucTin;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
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
        $data = $request->safe()->except(['tep_dai_dien', 'tep_anh', 'xoa_anh', 'anh_dai_dien']);
        $newPaths = [];
        try {
            if ($request->hasFile('tep_dai_dien')) {
                $path = $request->file('tep_dai_dien')->store('tin-tuc', 'public');
                if (!$path) throw new \RuntimeException('Không lưu được ảnh đại diện.');
                $newPaths[] = $path; $data['anh_dai_dien'] = $path;
            } elseif ($request->boolean('xoa_anh')) $data['anh_dai_dien'] = null;
            $inline = [];
            foreach ($request->file('tep_anh', []) as $key => $file) {
                $path = $file->store('tin-tuc/noi-dung', 'public');
                if (!$path) throw new \RuntimeException('Không lưu được ảnh nội dung.');
                $newPaths[] = $path; $inline[$key] = $path;
            }
            if (isset($data['noi_dung'])) $data['noi_dung'] = \App\Support\NoiDungTinTuc::replace($data['noi_dung'], $inline, (string)$post->noi_dung);
            DB::transaction(function () use ($request, $post, $data) {
                if (!$post->exists) {
                    $data['danh_muc_tin_id'] ??= DanhMucTin::orderBy('id')->value('id')
                        ?? DanhMucTin::create(['ten_danh_muc'=>'Tin tức HP', 'duong_dan'=>'tin-tuc-hp', 'trang_thai'=>'HOAT_DONG'])->id;
                    if (empty($data['duong_dan'])) {
                        $base = rtrim(Str::limit(Str::slug($data['tieu_de']) ?: 'tin-tuc', 170, ''), '-');
                        $slug = $base; $suffix = 2;
                        while (TinTuc::where('duong_dan', $slug)->exists()) $slug = $base.'-'.$suffix++;
                        $data['duong_dan'] = $slug;
                    }
                    $data['trang_thai'] ??= 'NHAP';
                    $post->nguoi_tao_id = $request->user()->id;
                }
                if (isset($data['noi_dung'])) $data['tom_tat'] = \App\Support\NoiDungTinTuc::excerpt($data['noi_dung']);
                // Publish immediately. Store UTC; readers format the instant in Vietnam time.
                if (($data['trang_thai'] ?? null) === 'CONG_KHAI') $data['xuat_ban_luc'] = now('Asia/Ho_Chi_Minh')->utc();
                elseif (($data['trang_thai'] ?? null) === 'NHAP') $data['xuat_ban_luc'] = null;
                $post->fill($data);
                $post->saveOrFail();
            });
        } catch (\Throwable $error) {
            foreach ($newPaths as $path) \Illuminate\Support\Facades\Storage::disk('public')->delete($path);
            throw $error;
        }
        // Removed associations retain older media, which may be shared by imported articles.
        return $this->response($post->refresh()->load('danhMucTin'), $status === 201 ? 'Tạo bài viết thành công.' : 'Cập nhật bài viết thành công.', $status);
    }

    private function response(TinTuc $post, string $message = 'Thông tin bài viết.', int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => new TinTucResource($post)], $status);
    }
}
