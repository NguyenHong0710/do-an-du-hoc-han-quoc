<?php

namespace App\Http\Controllers;

use App\Http\Requests\NopTruongRequest;
use App\Http\Resources\LanNopTruongResource;
use App\Support\FileGiayTo;
use App\Support\QuyenDangKyTruong;
use App\Support\RaSoatNopTruong;
use App\Support\XacNhanNopTruong;
use App\Support\XuLyYeuCauGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NopTruongController extends Controller
{
    private function context(Request $request, string $hoSo, string $dangKy): array
    {
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);

        return [$file, $file->dangKyTruong()->findOrFail($dangKy)];
    }

    public function review(Request $request, string $hoSo, string $dangKy)
    {
        $review = DB::transaction(function () use ($request, $hoSo, $dangKy) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->lockForUpdate()->firstOrFail();
            $registration = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();

            return RaSoatNopTruong::inspect($file, $registration);
        }, 3);
        unset($review['snapshots'],$review['hash_noi_dung']);

        return response()->json(['success' => true, 'data' => $review]);
    }

    public function index(Request $request, string $hoSo, string $dangKy)
    {
        [, $registration] = $this->context($request, $hoSo, $dangKy);
        $page = $registration->lanNop()->orderByDesc('so_lan_nop')->paginate($this->pageSize($request));

        return response()->json(['success' => true, 'data' => ['items' => LanNopTruongResource::collection($page->getCollection())->resolve($request), 'pagination' => $this->pagination($page)]]);
    }

    public function show(Request $request, string $hoSo, string $dangKy, string $lanNop)
    {
        [, $registration] = $this->context($request, $hoSo, $dangKy);

        return response()->json(['success' => true, 'data' => new LanNopTruongResource($registration->lanNop()->with('chiTiet')->findOrFail($lanNop))]);
    }

    public function store(NopTruongRequest $request, string $hoSo, string $dangKy)
    {
        return $this->mutation(function () use ($request, $hoSo, $dangKy) {
            [$submission,$replay] = XacNhanNopTruong::submit($request->user(), $hoSo, $dangKy, $request->validated());

            return response()->json(['success' => true, 'message' => $replay ? 'Yêu cầu này đã được ghi nhận trước đó.' : 'Đã xác nhận lần nộp thực tế cho trường.',
                'da_ghi_nhan_truoc' => $replay, 'data' => new LanNopTruongResource($submission->load('chiTiet'))], $replay ? 200 : 201);
        });
    }

    public function feedbacks(Request $request, string $hoSo, string $dangKy, string $lanNop)
    {
        [, $registration] = $this->context($request, $hoSo, $dangKy);
        $registration->lanNop()->findOrFail($lanNop);
        $page = $registration->lichSu()->where('lan_nop_id', $lanNop)->where('su_kien', 'PHAN_HOI_TRUONG')->orderByDesc('id')->paginate($this->pageSize($request));
        $items = $page->getCollection()->map(fn ($event) => [...$event->only(['id', 'phan_hoi', 'phan_hoi_luc', 'noi_dung_phan_hoi', 'yeu_cau_bo_sung_ids', 'created_at']),
            ...($request->user()->role !== 'STUDENT' ? $event->only(['ly_do', 'nguoi_thuc_hien_id']) : [])]);

        return response()->json(['success' => true, 'data' => ['items' => $items, 'pagination' => $this->pagination($page)]]);
    }

    public function feedback(NopTruongRequest $request, string $hoSo, string $dangKy, string $lanNop)
    {
        return $this->mutation(function () use ($request, $hoSo, $dangKy, $lanNop) {
            XacNhanNopTruong::feedback($request->user(), $hoSo, $dangKy, $lanNop, $request->validated());

            return response()->json(['success' => true, 'message' => 'Đã ghi nhận phản hồi từ trường.']);
        });
    }

    public function download(Request $request, string $hoSo, string $dangKy, string $lanNop, string $phienBan)
    {
        $request->validate(['xem' => ['sometimes', 'boolean'], 'file_index' => ['sometimes','integer','min:0','max:19']]);
        [$file,$registration] = $this->context($request, $hoSo, $dangKy);
        $submission = $registration->lanNop()->findOrFail($lanNop);
        $detail = $submission->chiTiet()->where('phien_ban_giay_to_id', $phienBan)->firstOrFail();
        $doc = $registration->yeuCauGiayTo()->findOrFail($detail->yeu_cau_giay_to_truong_id);
        $query = $doc->nguon_tai_lieu === 'CHUNG' ? XuLyYeuCauGiayTo::commonVersions($file, $doc) : $doc->phienBan();
        $version = $query->findOrFail($phienBan);

        return FileGiayTo::stream($version, $doc->nguon_tai_lieu === 'CHUNG' ? 'giay-to/'.$version->giay_to_ho_so_id : 'yeu-cau-truong/'.$doc->id, $request->boolean('xem'),$request->has('file_index')?$request->integer('file_index'):null);
    }

    private function mutation(callable $operation)
    {
        try {
            return $operation();
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Chưa xác định được kết quả ghi. Hãy tải lại lịch sử; không tạo mã gửi mới khi chưa kiểm tra.'], 503);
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
}
