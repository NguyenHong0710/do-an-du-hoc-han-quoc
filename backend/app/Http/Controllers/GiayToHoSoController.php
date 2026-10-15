<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaiGiayToRequest;
use App\Http\Requests\XuLyGiayToRequest;
use App\Http\Resources\GiayToHoSoResource;
use App\Http\Resources\PhienBanGiayToResource;
use App\Support\FileGiayTo;
use App\Support\QuyenDangKyTruong;
use App\Support\XacNhanDanhSachGiayTo;
use App\Support\XuLyGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use League\Flysystem\FilesystemException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GiayToHoSoController extends Controller
{
    public function index(Request $request, string $hoSo): JsonResponse
    {
        $filters = $this->filters($request);

        return DB::transaction(function () use ($request, $hoSo, $filters) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $page = $file->giayToHoSo()->with(['loaiGiayTo', 'phienBanHienTai'])->withMax('lichSu', 'id')
                ->orderBy('id')->paginate($filters['per_page'] ?? 15);
            $documents = $file->giayToHoSo()->with(['loaiGiayTo', 'phienBanHienTai'])->withMax('lichSu', 'id')->orderBy('id')->get();

            return response()->json(['success' => true, 'data' => [
                'ho_so' => [...$file->only(['id', 'ma_ho_so', 'trang_thai']), 'ho_ten' => $file->hocSinh->ho_ten],
                'items' => GiayToHoSoResource::collection($page->getCollection())->resolve($request),
                'pagination' => $this->pagination($page),
                'xac_nhan_danh_sach' => XacNhanDanhSachGiayTo::review($file, $documents, $request->user()),
            ]]);
        });
    }

    public function show(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        return DB::transaction(function () use ($request, $hoSo, $giayTo) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $doc = $file->giayToHoSo()->with(['loaiGiayTo', 'phienBanHienTai'])->withMax('lichSu', 'id')->findOrFail($giayTo);

            return response()->json(['success' => true, 'data' => (new GiayToHoSoResource($doc))->resolve($request)]);
        });
    }

    public function confirmList(Request $request, string $hoSo): JsonResponse
    {
        $rules = ['ma_ra_soat' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'da_ra_soat' => ['required', 'boolean', 'accepted']];
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }
        $data = $request->validate($rules);
        try {
            XacNhanDanhSachGiayTo::confirm($request->user(), $hoSo, $data['ma_ra_soat']);

            return response()->json(['success' => true, 'message' => 'Đã xác nhận hoàn tất rà soát giấy tờ.']);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Không xác nhận được kết quả lưu. Hãy tải lại danh sách trước khi thử lại.'], 503);
        }
    }

    public function versions(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        $filters = $this->filters($request);
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $doc = $file->giayToHoSo()->findOrFail($giayTo);
        $page = $doc->phienBan()->orderByDesc('so_phien_ban')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'data' => [
            'items' => PhienBanGiayToResource::collection($page->getCollection())->resolve($request), 'pagination' => $this->pagination($page),
        ]]);
    }

    public function history(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        $filters = $this->filters($request);
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $doc = $file->giayToHoSo()->findOrFail($giayTo);
        $page = $doc->lichSu()->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'data' => ['items' => $page->getCollection()->map(fn ($event) => [
            ...$event->only(['id', 'phien_ban_giay_to_id', 'su_kien', 'trang_thai_truoc', 'trang_thai_sau',
                'noi_dung_cong_khai', 'ban_giay_truoc', 'ban_giay_sau', 'ngay_nhan_truoc', 'ngay_nhan_sau', 'created_at']),
            ...($request->user()->role !== 'STUDENT' ? $event->only(['ghi_chu_noi_bo', 'nguoi_thuc_hien_id']) : []),
        ]), 'pagination' => $this->pagination($page)]]);
    }

    public function upload(TaiGiayToRequest $request, string $hoSo, string $giayTo): JsonResponse
    {
        return $this->mutation(fn () => XuLyGiayTo::upload($request->user(), $hoSo, $giayTo, $request->validated(), $request->file('file')),
            'Đã tải phiên bản mới; chờ kiểm tra.', 201);
    }

    public function act(XuLyGiayToRequest $request, string $hoSo, string $giayTo): JsonResponse
    {
        return $this->mutation(fn () => XuLyGiayTo::act($request->user(), $hoSo, $giayTo, $request->validated()),
            'Đã cập nhật giấy tờ và lưu lịch sử.');
    }

    public function download(Request $request, string $hoSo, string $giayTo, string $phienBan): StreamedResponse
    {
        $request->validate(['xem' => ['sometimes', 'boolean']]);
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $doc = $file->giayToHoSo()->findOrFail($giayTo);
        $version = $doc->phienBan()->findOrFail($phienBan);

        return FileGiayTo::stream($version, 'giay-to/'.$doc->id, $request->boolean('xem'));
    }

    private function filters(Request $request): array
    {
        return $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
    }

    private function mutation(callable $write, string $message, int $status = 200): JsonResponse
    {
        try {
            return response()->json(['success' => true, 'message' => $message, 'data' => new GiayToHoSoResource($write())], $status);
        } catch (QueryException|FilesystemException $exception) {
            // Storage/SQL exceptions can contain private paths, including when APP_DEBUG=true.
            report($exception);

            return response()->json(['success' => false, 'message' => 'Không xác nhận được kết quả lưu giấy tờ. Hãy tải lại trước khi thử lại.'], 503);
        }
    }

    private function pagination($page): array
    {
        return ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }
}
