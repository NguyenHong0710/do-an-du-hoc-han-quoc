<?php

namespace App\Http\Controllers;

use App\Http\Resources\PublicTruongResource;
use App\Models\KhuVuc;
use App\Models\Truong;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicTruongController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'khu_vuc_id' => ['nullable', 'integer', 'min:1'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = Truong::where('trang_thai', 'CONG_KHAI')->with('khuVuc');
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($q) => $q->whereRaw("ten_truong LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("ten_tieng_han LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("ten_tieng_anh LIKE ? ESCAPE '!'", [$search]));
        }
        if ($filters['khu_vuc_id'] ?? null) {
            $query->where('khu_vuc_id', $filters['khu_vuc_id']);
        }
        $page = $query->orderBy('ten_truong')->orderBy('id')->paginate($filters['per_page'] ?? 9);
        // Include all regions with public schools, independently of this page's filters.
        $regions = KhuVuc::whereIn('id', Truong::select('khu_vuc_id')->where('trang_thai', 'CONG_KHAI'))
            ->orderBy('ten_khu_vuc')->get(['id', 'ma_khu_vuc', 'ten_khu_vuc']);

        return response()->json(['success' => true, 'message' => 'Danh sách trường công khai.', 'data' => [
            'items' => PublicTruongResource::collection($page->getCollection())->resolve($request),
            'khu_vuc' => $regions,
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]])->header('Cache-Control', 'no-store');
    }

    public function show(string $id): JsonResponse
    {
        $school = Truong::where('trang_thai', 'CONG_KHAI')->with([
            'khuVuc',
            'chuongTrinhTruong' => fn ($query) => $query->where('trang_thai', 'CONG_KHAI')
                ->with(['heDuHoc', 'nganhHoc'])->orderByDesc('nam_tuyen_sinh')->orderBy('thang_nhap_hoc')->orderBy('id'),
        ])->findOrFail($id);

        return response()->json(['success' => true, 'message' => 'Thông tin trường công khai.',
            'data' => new PublicTruongResource($school),
        ])->header('Cache-Control', 'no-store');
    }
}
