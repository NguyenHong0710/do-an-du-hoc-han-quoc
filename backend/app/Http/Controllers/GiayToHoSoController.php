<?php

namespace App\Http\Controllers;

use App\Http\Requests\TaiBoScanRequest;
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
    public function checklist(Request $request, string $hoSo): JsonResponse
    {
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*' => ['array:id,yeu_cau_nop,phien_ban_cap_nhat'],
            'items.*.id' => ['required', 'integer', 'distinct:strict'],
            'items.*.yeu_cau_nop' => ['required', 'boolean'],
            'items.*.phien_ban_cap_nhat' => ['required', 'integer', 'min:0']]);
        try {
            \App\Support\ChecklistGiayTo::update($request->user(), $hoSo, $data['items']);
            return response()->json(['success' => true, 'message' => 'Đã lưu danh sách giấy tờ.']);
        } catch (QueryException $failure) {
            report($failure);
            return response()->json(['success' => false, 'message' => 'Chưa xác nhận được kết quả lưu. Hãy tải lại checklist.'], 503);
        }
    }

    public function workflow(Request $request, string $hoSo): JsonResponse
    {
        return DB::transaction(function () use ($request, $hoSo) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            return response()->json(['success' => true, 'data' => [
                ...\App\Support\QuyTrinhBuoc03::publicReview($file, $request->user()->role === 'STUDENT'),
                'can_cap_nhat' => in_array($request->user()->role, ['ADMIN', 'STAFF'], true) && $file->trang_thai === 'DANG_XU_LY',
                'checklist_san_sang' => \App\Support\ChecklistGiayTo::ready(),
            ]]);
        });
    }

    public function requestSubmission(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        $data = $request->validate(['phien_ban_cap_nhat' => ['required', 'integer', 'min:0']]);
        try {
            \App\Support\ChecklistGiayTo::requestSubmission($request->user(), $hoSo, $giayTo, $data['phien_ban_cap_nhat']);
            return response()->json(['success' => true, 'message' => 'Đã ghi nhận yêu cầu file; yêu cầu đã gửi không gửi lại.']);
        } catch (QueryException $failure) {
            report($failure);
            return response()->json(['success' => false, 'message' => 'Chưa xác nhận được kết quả gửi. Hãy tải lại giấy tờ.'], 503);
        }
    }

    public function requestPaper(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        $data = $request->validate(['phien_ban_cap_nhat' => ['required', 'integer', 'min:0'],
            'so_ban_can_nop' => ['required', 'integer', 'min:1', 'max:10000'],
            'huong_dan_nop' => ['nullable', 'string', 'max:4000']]);
        try {
            \App\Support\ChecklistGiayTo::requestPaper($request->user(), $hoSo, $giayTo, $data);
            return response()->json(['success' => true, 'message' => 'Đã ghi nhận yêu cầu bản giấy. Không gửi lại yêu cầu trùng hoặc giấy tờ đã nhận đủ hợp lệ.']);
        } catch (QueryException $failure) {
            report($failure);
            return response()->json(['success' => false, 'message' => 'Chưa xác nhận được kết quả gửi. Hãy tải lại giấy tờ.'], 503);
        }
    }

    public function reviewBatch(Request $request, string $hoSo): JsonResponse
    {
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['array:id,phien_ban_cap_nhat,phien_ban_giay_to_id,thao_tac,noi_dung,so_ban_can_nop,huong_dan_nop'],
            'items.*.id' => ['required', 'integer', 'distinct'], 'items.*.phien_ban_cap_nhat' => ['required', 'integer', 'min:0'],
            'items.*.phien_ban_giay_to_id' => ['required', 'integer', 'min:1'], 'items.*.thao_tac' => ['required', 'in:DUYET,TU_CHOI'],
            'items.*.noi_dung' => ['nullable', 'string', 'max:4000'], 'items.*.so_ban_can_nop' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'items.*.huong_dan_nop' => ['nullable', 'string', 'max:4000']]);
        \App\Support\XuLyLoGiayTo::review($request->user(), $hoSo, $data['items']);
        return response()->json(['success' => true, 'message' => 'Đã lưu kết quả kiểm tra. File hợp lệ tự chuyển sang yêu cầu bản giấy; học viên nhận một thông báo tổng hợp.']);
    }

    public function receiveBatch(Request $request, string $hoSo): JsonResponse
    {
        $data = $request->validate(['items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['array:id,phien_ban_cap_nhat,so_ban_can_nop,so_ban_da_nhan,ban_giay_hop_le,noi_dung'],
            'items.*.id' => ['required', 'integer', 'distinct'], 'items.*.phien_ban_cap_nhat' => ['required', 'integer', 'min:0'],
            'items.*.so_ban_can_nop' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'items.*.ban_giay_hop_le' => ['sometimes', 'boolean', 'accepted'], 'items.*.noi_dung' => ['nullable', 'string', 'max:4000'],
            'items.*.so_ban_da_nhan' => ['required', 'integer', 'min:0', 'max:10000']]);
        \App\Support\XuLyLoGiayTo::receive($request->user(), $hoSo, $data['items']);
        return response()->json(['success' => true, 'message' => 'Đã tiếp nhận bản giấy theo số lượng thực tế.']);
    }

    public function uploadBatch(\App\Http\Requests\TaiLoScanRequest $request, string $hoSo): JsonResponse
    {
        \App\Support\XuLyLoGiayTo::upload($request->user(), $hoSo, $request->validated()['items']);
        return response()->json(['success' => true, 'message' => 'Đã gửi các giấy tờ đã chọn. Các loại còn thiếu có thể nộp ở lượt khác.'], 201);
    }

    public function processBatch(Request $request, string $hoSo): JsonResponse
    {
        $data=$request->validate(['items'=>['required','array','min:1','max:1000'],'items.*'=>['array:id,phien_ban_cap_nhat'],
            'items.*.id'=>['required','integer','distinct'],'items.*.phien_ban_cap_nhat'=>['required','integer','min:0'],
            'trang_thai'=>['required','in:NOT_STARTED,PROCESSING,COMPLETED'],'ghi_chu_noi_bo'=>['nullable','string','max:4000']]);
        DB::transaction(function()use($request,$hoSo,$data){
            \App\Support\QuyenGiayTo::lockFile($request->user(),$hoSo);
            foreach($data['items'] as $item)\App\Support\XuLyBuoc03GiayTo::update($request->user(),$hoSo,(string)$item['id'],[
                'thao_tac'=>'DICH_CONG_CHUNG','phien_ban_cap_nhat'=>$item['phien_ban_cap_nhat'],'trang_thai'=>$data['trang_thai'],
                'noi_dung'=>match($data['trang_thai']){'COMPLETED'=>'Đã hoàn thành dịch thuật công chứng.','PROCESSING'=>'Đã chuyển sang dịch thuật công chứng.',default=>'Dịch thuật công chứng: chưa thực hiện.'},
                'ghi_chu_noi_bo'=>$data['ghi_chu_noi_bo']??null]);
        },3);
        return response()->json(['success'=>true,'message'=>'Đã cập nhật dịch thuật công chứng.']);
    }

    public function stampSet(Request $request, string $hoSo): JsonResponse
    {
        $data = $request->validate(['loai_bo' => ['required', 'in:THPT,DAI_HOC'], 'items' => ['required','array','min:1'],
            'items.*' => ['array:id,phien_ban_cap_nhat'], 'items.*.id' => ['required','integer','distinct'],
            'items.*.phien_ban_cap_nhat' => ['required','integer','min:0']]);
        \App\Support\XuLyBuoc03GiayTo::stampSet($request->user(), $hoSo, $data['loai_bo'], $data['items']);
        return response()->json(['success' => true, 'message' => 'Đã xác định bộ giấy tờ xin tem.']);
    }

    public function workflowUpdate(\App\Http\Requests\Buoc03GiayToRequest $request, string $hoSo, string $giayTo): JsonResponse
    {
        \App\Support\XuLyBuoc03GiayTo::update($request->user(), $hoSo, $giayTo, $request->validated());
        return response()->json(['success' => true, 'message' => 'Đã lưu xử lý Bước 03 và lịch sử.']);
    }

    public function index(Request $request, string $hoSo): JsonResponse
    {
        $filters = $this->filters($request);

        return DB::transaction(function () use ($request, $hoSo, $filters) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $page = $this->documentQuery($file, $request)->with(['loaiGiayTo', 'phienBanHienTai.nguoiTaiLen.nhanVien', 'phienBanHienTai.nguoiTaiLen.hocSinh'])->withMax('lichSu', 'id')
                ->orderBy('id')->paginate($filters['per_page'] ?? 15);
            $history = $page->getCollection()->isNotEmpty() && \App\Support\QuyTrinhBuoc03::ready() ? \App\Support\DocumentHistoryBatch::forDocuments($page->getCollection()) : null;

            return response()->json(['success' => true, 'data' => [
                'ho_so' => [...$file->only(['id', 'ma_ho_so', 'trang_thai']), 'ho_ten' => $file->hocSinh->ho_ten],
                'items' => $page->getCollection()->map(fn ($doc) => (new GiayToHoSoResource($doc))->withHistory($history)->resolve($request))->all(),
                'pagination' => $this->pagination($page),
                'xac_nhan_danh_sach' => null,
            ]]);
        });
    }

    public function show(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        return DB::transaction(function () use ($request, $hoSo, $giayTo) {
            $file = QuyenDangKyTruong::hoSo($request->user())->whereKey($hoSo)->sharedLock()->firstOrFail();
            $doc = $this->documentQuery($file, $request)->with(['loaiGiayTo', 'phienBanHienTai.nguoiTaiLen.nhanVien', 'phienBanHienTai.nguoiTaiLen.hocSinh'])->withMax('lichSu', 'id')->findOrFail($giayTo);

            $data = (new GiayToHoSoResource($doc))->resolve($request);
            if (in_array($request->user()->role, ['ADMIN', 'STAFF'], true)) {
                $reason = XuLyGiayTo::managerUploadBlockReason($file, $doc);
                $data['can_tai_file'] = $reason === null;
                $data['ly_do_khoa_tai_file'] = $reason;
            }
            return response()->json(['success' => true, 'data' => $data]);
        });
    }

    public function confirmList(Request $request, string $hoSo): JsonResponse
    {
        if (\App\Support\TiepNhanGiayTo::ready()) QuyenDangKyTruong::loi('Hoàn thiện hồ sơ tại Bước 03 sau khi nhận đủ và xử lý giấy tờ.');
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
        $doc = $this->documentQuery($file, $request)->findOrFail($giayTo);
        $page = $doc->phienBan()->with(['nguoiTaiLen.nhanVien', 'nguoiTaiLen.hocSinh'])->orderByDesc('so_phien_ban')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'data' => [
            'items' => PhienBanGiayToResource::collection($page->getCollection())->resolve($request), 'pagination' => $this->pagination($page),
        ]]);
    }

    public function history(Request $request, string $hoSo, string $giayTo): JsonResponse
    {
        $filters = $this->filters($request);
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $doc = $this->documentQuery($file, $request)->findOrFail($giayTo);
        $page = $doc->lichSu()->when(\App\Support\TiepNhanGiayTo::ready(), fn ($query) => $query->whereIn('su_kien', ['YEU_CAU_NOP', 'YEU_CAU_FILE', 'DUYET', 'TU_CHOI',
            'YEU_CAU_BO_SUNG', 'YEU_CAU_BAN_GIAY', 'NHAN_BAN', 'BAN_GIAY', 'DICH_THUAT', 'CONG_CHUNG', 'DICH_CONG_CHUNG', 'CHON_BO_TEM']))
            ->where(fn($q)=>$q->whereNull('ghi_chu_noi_bo')->orWhere('ghi_chu_noi_bo','not like','%dữ liệu thử nghiệm%'))
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'data' => ['items' => $page->getCollection()->map(fn ($event) => [
            'mo_ta' => \App\Support\NhatKyHoSo::document($event),
            'nguoi_thuc_hien' => \App\Support\NhatKyHoSo::actor(\App\Models\NguoiDung::find($event->nguoi_thuc_hien_id)),
            ...$event->only(['id', 'phien_ban_giay_to_id', 'su_kien', 'trang_thai_truoc', 'trang_thai_sau',
                'noi_dung_cong_khai', 'ban_giay_truoc', 'ban_giay_sau', 'ngay_nhan_truoc', 'ngay_nhan_sau', 'created_at']),
            'chi_tiet_truoc' => $this->publicWorkflowHistory($event->chi_tiet_truoc),
            'chi_tiet_sau' => $this->publicWorkflowHistory($event->chi_tiet_sau),
            ...($request->user()->role !== 'STUDENT' ? $event->only(['ghi_chu_noi_bo', 'nguoi_thuc_hien_id']) : []),
        ]), 'pagination' => $this->pagination($page)]]);
    }

    private function publicWorkflowHistory(?array $snapshot): ?array
    {
        if ($snapshot === null) return null;

        return [
            'yeu_cau' => \Illuminate\Support\Arr::only($snapshot['yeu_cau'] ?? [], [
                'cau_hinh_ban_giay_luc', 'can_dich_thuat', 'can_cong_chung', 'thuoc_bo_tem', 'dich_thuat', 'cong_chung', 'yeu_cau_nop', 'so_ban_can_nop', 'so_ban_da_nhan', 'huong_dan_nop', 'ban_giay_hop_le', 'yeu_cau_nop_luc', 'ban_giay',
            ]),
            'ban_giay' => array_map(fn ($copy) => \Illuminate\Support\Arr::only($copy,
                ['loai_ban', 'so_can_nop', 'so_da_nhan', 'ap_dung']), $snapshot['ban_giay'] ?? []),
        ];
    }

    public function upload(TaiBoScanRequest $request, string $hoSo, string $giayTo): JsonResponse
    {
        return $this->mutation(fn () => XuLyGiayTo::upload($request->user(), $hoSo, $giayTo, $request->validated(), $request->file('files') ?? $request->file('file')),
            'Đã tải phiên bản mới; chờ kiểm tra.', 201);
    }

    public function act(XuLyGiayToRequest $request, string $hoSo, string $giayTo): JsonResponse
    {
        return $this->mutation(fn () => XuLyGiayTo::act($request->user(), $hoSo, $giayTo, $request->validated()),
            'Đã cập nhật giấy tờ và lưu lịch sử.');
    }

    public function download(Request $request, string $hoSo, string $giayTo, string $phienBan): StreamedResponse
    {
        $request->validate(['xem' => ['sometimes', 'boolean'], 'file_index' => ['sometimes','integer','min:0','max:19']]);
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $doc = $this->documentQuery($file, $request)->findOrFail($giayTo);
        $version = $doc->phienBan()->findOrFail($phienBan);

        return FileGiayTo::stream($version, 'giay-to/'.$doc->id, $request->boolean('xem'),$request->has('file_index')?$request->integer('file_index'):null);
    }

    private function documentQuery($file, Request $request)
    {
        return $file->giayToHoSo()->when($request->user()->role === 'STUDENT' && \Illuminate\Support\Facades\Schema::hasColumn('giay_to_ho_so', 'yeu_cau_nop'), fn ($q) => $q->where('yeu_cau_nop', true));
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
