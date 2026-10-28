<?php

namespace App\Http\Controllers;

use App\Http\Requests\XuLyYeuCauGiayToRequest;
use App\Http\Requests\YeuCauGiayToTruongRequest;
use App\Http\Resources\PhienBanGiayToResource;
use App\Http\Resources\YeuCauGiayToTruongResource;
use App\Models\YeuCauGiayToTruong;
use App\Support\FileGiayTo;
use App\Support\QuyenDangKyTruong;
use App\Support\XuLyYeuCauGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class YeuCauGiayToTruongController extends Controller
{
    private function context(Request $request, string $hoSo, string $dangKy, ?string $yeuCau = null): array
    {
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $registration = $file->dangKyTruong()->findOrFail($dangKy);

        return [$file, $registration, $yeuCau ? $registration->yeuCauGiayTo()->findOrFail($yeuCau) : null];
    }

    public function index(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        $size = $this->pageSize($request);

        return DB::transaction(function () use ($request, $hoSo, $dangKy, $size) {
            [$file, $registration] = $this->context($request, $hoSo, $dangKy);
            $file->newQuery()->whereKey($file->id)->sharedLock()->firstOrFail();
            $page = $registration->yeuCauGiayTo()->with('phienBanDuocChon')->withMax('lichSu', 'id')->orderBy('id')->paginate($size);

            return response()->json(['success' => true, 'data' => ['items' => YeuCauGiayToTruongResource::collection($page->getCollection())->resolve($request),
                'pagination' => $this->pagination($page), 'co_yeu_cau' => $page->total() > 0,
                'ho_so' => $file->only(['id', 'trang_thai']), 'dang_ky_truong_id' => $registration->id]]);
        });
    }

    public function show(Request $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        return DB::transaction(function () use ($request, $hoSo, $dangKy, $yeuCau) {
            [$file, $registration] = $this->context($request, $hoSo, $dangKy);
            $file->newQuery()->whereKey($file->id)->sharedLock()->firstOrFail();
            $doc = $registration->yeuCauGiayTo()->with('phienBanDuocChon')->withMax('lichSu', 'id')->findOrFail($yeuCau);

            return response()->json(['success' => true, 'data' => new YeuCauGiayToTruongResource($doc)]);
        });
    }

    public function types(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        [$file] = $this->context($request, $hoSo, $dangKy);

        return response()->json(['success' => true, 'data' => $file->giayToHoSo()->with('loaiGiayTo')->orderBy('id')->get()
            ->map(fn ($doc) => $doc->loaiGiayTo->only(['id', 'ma_loai', 'ten_loai']))]);
    }

    public function candidates(Request $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        $size = $this->pageSize($request);
        [$file, , $doc] = $this->context($request, $hoSo, $dangKy, $yeuCau);
        abort_unless($doc->nguon_tai_lieu === 'CHUNG', 404);
        $page = XuLyYeuCauGiayTo::commonVersions($file, $doc)->orderByDesc('so_phien_ban')->paginate($size);

        return $this->versionPage($request, $page);
    }

    public function versions(Request $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        $size = $this->pageSize($request);
        [$file, , $doc] = $this->context($request, $hoSo, $dangKy, $yeuCau);
        $query = $doc->nguon_tai_lieu === 'RIENG' ? $doc->phienBan() : $this->usedCommon($file, $doc);

        return $this->versionPage($request, $query->orderByDesc('so_phien_ban')->paginate($size));
    }

    private function usedCommon($file, $doc)
    {
        return XuLyYeuCauGiayTo::commonVersions($file, $doc)->where(fn ($q) => $q->whereKey($doc->phien_ban_duoc_chon_id)
            ->orWhereIn('id', $doc->lichSu()->select('phien_ban_truoc_id')->whereNotNull('phien_ban_truoc_id'))
            ->orWhereIn('id', $doc->lichSu()->select('phien_ban_sau_id')->whereNotNull('phien_ban_sau_id')));
    }

    public function history(Request $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        $size = $this->pageSize($request);
        [, , $doc] = $this->context($request, $hoSo, $dangKy, $yeuCau);
        $page = $doc->lichSu()->orderByDesc('id')->paginate($size);
        $publicSnapshot = fn ($value) => $value === null ? null : array_intersect_key($value, array_flip(YeuCauGiayToTruong::PUBLIC_FIELDS));
        $items = $page->getCollection()->map(fn ($e) => [...$e->only(['id', 'su_kien', 'phien_ban_truoc_id', 'phien_ban_sau_id', 'noi_dung_cong_khai', 'created_at']),
            'truoc' => $publicSnapshot($e->truoc), 'sau' => $publicSnapshot($e->sau),
            ...($request->user()->role !== 'STUDENT' ? $e->only(['ghi_chu_noi_bo', 'ghi_chu_noi_bo_truoc', 'ghi_chu_noi_bo_sau', 'nguoi_thuc_hien_id']) : [])]);

        return response()->json(['success' => true, 'data' => ['items' => $items, 'pagination' => $this->pagination($page)]]);
    }

    public function store(YeuCauGiayToTruongRequest $request, string $hoSo, string $dangKy): JsonResponse
    {
        if (\App\Support\GiayToBoSung::ready()) {
            $this->context($request, $hoSo, $dangKy);
            abort(410, 'Tạo yêu cầu bổ sung tại Bước 03. Không tạo checklist riêng tại Bước 04.');
        }
        return $this->mutation(fn () => XuLyYeuCauGiayTo::metadata($request->user(), $hoSo, $dangKy, null, $request->validated()), 201);
    }

    public function update(YeuCauGiayToTruongRequest $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        return $this->mutation(fn () => XuLyYeuCauGiayTo::metadata($request->user(), $hoSo, $dangKy, $yeuCau, $request->validated()));
    }

    public function act(XuLyYeuCauGiayToRequest $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        return $this->mutation(fn () => XuLyYeuCauGiayTo::act($request->user(), $hoSo, $dangKy, $yeuCau, $request->validated()));
    }

    public function upload(\App\Http\Requests\TaiBoScanRequest $request, string $hoSo, string $dangKy, string $yeuCau): JsonResponse
    {
        return $this->mutation(fn () => XuLyYeuCauGiayTo::upload($request->user(), $hoSo, $dangKy, $yeuCau, $request->validated(), $request->file('files') ?? $request->file('file')), 201);
    }

    public function download(Request $request, string $hoSo, string $dangKy, string $yeuCau, string $phienBan): StreamedResponse
    {
        $request->validate(['xem' => ['sometimes', 'boolean'], 'file_index' => ['sometimes','integer','min:0','max:19']]);
        [$file, , $doc] = $this->context($request, $hoSo, $dangKy, $yeuCau);
        $query = $doc->nguon_tai_lieu === 'RIENG' ? $doc->phienBan() : $this->usedCommon($file, $doc);
        $version = $query->findOrFail($phienBan);

        return FileGiayTo::stream($version, $doc->nguon_tai_lieu === 'RIENG' ? 'yeu-cau-truong/'.$doc->id : 'giay-to/'.$version->giay_to_ho_so_id, $request->boolean('xem'),$request->has('file_index')?$request->integer('file_index'):null);
    }

    private function mutation(callable $write, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'data' => new YeuCauGiayToTruongResource($write())], $status);
        } catch (QueryException|FilesystemException $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Không xác nhận được kết quả lưu. Hãy tải lại checklist trước khi thử lại.'], 503);
        }
    }

    private function pageSize(Request $request): int
    {
        return (int) ($request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']])['per_page'] ?? 15);
    }

    private function pagination($page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }

    private function versionPage(Request $request, $page): JsonResponse
    {
        return response()->json(['success' => true, 'data' => ['items' => PhienBanGiayToResource::collection($page->getCollection())->resolve($request), 'pagination' => $this->pagination($page)]]);
    }
}
