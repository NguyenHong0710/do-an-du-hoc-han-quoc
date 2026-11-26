<?php

namespace App\Http\Controllers;

use App\Http\Resources\DangKyTruongResource;
use App\Models\ChuongTrinhTruong;
use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Models\Truong;
use App\Support\QuyenDangKyTruong;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DangKyTruongController extends Controller
{
    private const QUAN_HE = ['chuongTrinhTruong.truong', 'chuongTrinhTruong.heDuHoc'];

    public function hoSo(Request $request): JsonResponse
    {
        if ($request->boolean('tong_quan')) return $this->workspace($request);
        $filters = $this->filters($request);
        $query = QuyenDangKyTruong::hoSo($request->user())->with('hocSinh');
        if ($search = trim($filters['search'] ?? '')) {
            $pattern = $this->pattern($search);
            $query->where(fn ($q) => $q->whereRaw("ma_ho_so LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('hocSinh', fn ($q) => $q->whereRaw("ho_ten LIKE ? ESCAPE '!'", [$pattern])));
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return $this->ok(['items' => $page->getCollection()->map(fn ($file) => $this->fileData($file)),
            'pagination' => $this->pagination($page)], 'Danh sách hồ sơ được xem đăng ký.');
    }

    private function workspace(Request $request): JsonResponse
    {
        $filters = $request->validate(['tong_quan'=>['required','boolean'], 'search'=>['nullable','string','max:255'],
            'cong_viec'=>['sometimes','in:ALL,cho_duyet,giay_to,bo_sung'], 'page'=>['sometimes','integer','min:1']]);
        // Count the complete authorized set before search/pagination. No derived state is persisted.
        $query = QuyenDangKyTruong::hoSo($request->user())->with('hocSinh')->withCount([
            'dangKyTruong as cho_duyet'=>fn($q)=>$q->where('trang_thai_phe_duyet','CHO_DUYET'),
            'giayToHoSo as giay_to'=>fn($q)=>$q->where('yeu_cau_nop',true)->whereIn('trang_thai',['SUBMITTED','PROCESSING']),
        ]);
        $rows = $query->orderByDesc('id')->get();
        $supplements = \App\Support\GiayToBoSung::ready() ? \App\Models\YeuCauGiayToTruong::query()
            ->whereHas('dangKyTruong',fn($q)=>$q->whereIn('ho_so_du_hoc_id',$rows->pluck('id'))
                ->whereNull('ket_thuc_theo_duoi_luc')->whereNotNull('ngay_nop')->where('ngay_nop','<=',now())
                ->whereIn('trang_thai',['DA_NOP','CHO_PHONG_VAN','DAU']))
            ->whereNotNull('ngay_yeu_cau_bo_sung')->whereNull('gui_bo_sung_luc')->where('trang_thai','<>','NOT_REQUIRED')
            ->with('dangKyTruong:id,ho_so_du_hoc_id')->get()->groupBy(fn($doc)=>$doc->dangKyTruong->ho_so_du_hoc_id) : collect();
        $items = $rows->map(fn($file)=>[...$this->fileData($file),
            'cho_duyet'=>$file->trang_thai==='DANG_XU_LY'?(int)$file->cho_duyet:0, 'giay_to'=>$file->trang_thai==='DANG_XU_LY'?(int)$file->giay_to:0,
            'bo_sung'=>$file->trang_thai==='DANG_XU_LY'?$supplements->get($file->id,collect())->count():0]);
        $totals = ['ho_so'=>$items->count(),'cho_duyet'=>$items->sum('cho_duyet'),'giay_to'=>$items->sum('giay_to'),'bo_sung'=>$items->sum('bo_sung')];
        $search = mb_strtolower(trim($filters['search']??''));$work=$filters['cong_viec']??'ALL';
        $filtered=$items->filter(fn($row)=>($search==='' || str_contains(mb_strtolower($row['ma_ho_so'].' '.$row['ho_ten']),$search)) && ($work==='ALL' || $row[$work]>0))->values();
        $page=(int)($filters['page']??1);$size=10;
        return $this->ok(['tong_quan'=>$totals,'items'=>$filtered->slice(($page-1)*$size,$size)->values(),
            'pagination'=>['current_page'=>$page,'last_page'=>max(1,(int)ceil($filtered->count()/$size)),'total'=>$filtered->count()]],'Tổng quan hồ sơ trong phạm vi được xem.');
    }

    public function index(Request $request, string $hoSo): JsonResponse
    {
        $file = QuyenDangKyTruong::hoSo($request->user())->with('hocSinh')->findOrFail($hoSo);
        $filters = $this->filters($request);
        $query = $file->dangKyTruong()->with(self::QUAN_HE)->withMax('lichSu', 'id');
        $workflowReady = \App\Support\Buoc02::ready();
        if ($workflowReady) {
            if ($filters['buoc_04'] ?? false) $query->where(fn ($q) => $q->where('trang_thai_phe_duyet','DA_DUYET')->orWhereNotNull('ngay_nop')->orWhereIn('trang_thai',['DA_NOP','CHO_PHONG_VAN','DAU','TRUOT']));
            // Apply the workflow order before pagination, including historical submissions.
            $query->orderByRaw("CASE WHEN trang_thai_phe_duyet = 'DA_DUYET' OR ngay_nop IS NOT NULL OR trang_thai IN ('DA_NOP','CHO_PHONG_VAN','DAU','TRUOT') THEN 0 ELSE 1 END")
                ->orderByRaw('thu_tu_uu_tien IS NULL')->orderBy('thu_tu_uu_tien');
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        $summary = null;
        if ($workflowReady) {
            $rows = $file->dangKyTruong()->with('chuongTrinhTruong')->get();
            $schools = fn ($list) => $list->map(fn ($r) => $r->chuongTrinhTruong->truong_id)->unique()->count();
            $occupied = \App\Support\Buoc02::occupied($file);
            $summary = ['dinh_chinh_san_sang' => \App\Support\DinhChinhDangKyTruong::ready(), 'da_duyet' => $schools($rows->where('trang_thai_phe_duyet', 'DA_DUYET')),
                'da_nop' => $schools($rows->filter(fn ($r) => $r->ngay_nop !== null)),
                'dang_xu_ly' => count($occupied),
                'buoc_03_hoan_thanh' => app(\App\Support\DieuKienNopSauBuoc03::class)->completed($file)];
        }
        return $this->ok(['ho_so' => $this->fileData($file), 'buoc_04' => $summary, 'quy_trinh_truong_san_sang' => \App\Support\QuyTrinhTruong::ready(),
            'items' => DangKyTruongResource::collection($page->getCollection())->resolve($request),
            'pagination' => $this->pagination($page)], 'Danh sách đăng ký trường.');
    }

    public function chuongTrinh(Request $request, string $hoSo): JsonResponse
    {
        if ($request->user()->role === 'STUDENT') \App\Support\Buoc02::requireReady();
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        if ($file->trang_thai !== 'DANG_XU_LY') {
            QuyenDangKyTruong::loi('Chỉ thêm đăng ký khi hồ sơ đang xử lý.');
        }
        $filters = $this->filters($request);
        $query = $this->chuongTrinhHopLe()->with(['truong', 'heDuHoc'])
            ->whereDoesntHave('dangKyTruong', fn ($q) => $q->where('ho_so_du_hoc_id', $file->id));
        if ($search = trim($filters['search'] ?? '')) {
            $pattern = $this->pattern($search);
            $query->where(fn ($q) => $q->whereRaw("ten_chuong_trinh LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("ma_chuong_trinh LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereHas('truong', fn ($q) => $q->whereRaw("ten_truong LIKE ? ESCAPE '!'", [$pattern])));
        }
        $page = $query->orderBy('nam_tuyen_sinh')->orderBy('thang_nhap_hoc')->orderBy('id')->paginate($filters['per_page'] ?? 15);

        return $this->ok(['items' => $page->getCollection()->map(fn ($program) => [
            ...$program->only(['id', 'ten_chuong_trinh', 'nam_tuyen_sinh', 'thang_nhap_hoc']),
            'truong' => $program->truong->ten_truong, 'he_du_hoc' => $program->heDuHoc->ma_he,
            'ngay_mo_don' => $program->ngay_mo_don?->format('Y-m-d'),
            'han_nop_ho_so' => $program->han_nop_ho_so?->format('Y-m-d'),
            'can_xac_minh_han_nop' => $program->han_nop_ho_so === null,
            'lich_tuyen_sinh' => \App\Support\LichTuyenSinh::describe($program),
        ]), 'pagination' => $this->pagination($page)], 'Chương trình có thể chuẩn bị đăng ký.');
    }

    public function store(Request $request, string $hoSo): JsonResponse
    {
        if (\App\Support\Buoc02::ready()) QuyenDangKyTruong::loi('Thêm và sắp xếp lựa chọn tại Bước 02 trong Tiến độ.');
        $snapshot = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $data = $this->validateWrite($request, ['chuong_trinh_truong_id' => ['required', 'integer', 'exists:chuong_trinh_truong,id'],
            'ghi_chu' => ['nullable', 'string', 'max:4000']]);
        $programSnapshot = ChuongTrinhTruong::findOrFail($data['chuong_trinh_truong_id']);
        try {
            $registration = DB::transaction(function () use ($request, $snapshot, $programSnapshot, $data) {
                // Match program writers: school -> program -> catalogs, then student -> file (Part A).
                $school = Truong::whereKey($programSnapshot->truong_id)->lockForUpdate()->firstOrFail();
                $program = ChuongTrinhTruong::whereKey($programSnapshot->id)->lockForUpdate()->firstOrFail();
                if ($program->truong_id !== $school->id) {
                    QuyenDangKyTruong::loi('Chương trình vừa đổi trường. Vui lòng tải lại.');
                }
                $system = $program->heDuHoc()->sharedLock()->firstOrFail();
                $industries = $program->nganhHoc()->orderBy('nganh_hoc.id')->sharedLock()->get();
                $region = $school->khuVuc()->sharedLock()->firstOrFail();
                $file = $this->khoaHoSo($snapshot);
                QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
                if ($program->trang_thai !== 'CONG_KHAI' || $school->trang_thai !== 'CONG_KHAI'
                    || $system->trang_thai !== 'HOAT_DONG' || $region->trang_thai !== 'HOAT_DONG'
                    || $industries->contains(fn ($item) => $item->trang_thai !== 'HOAT_DONG')
                    || ($program->han_nop_ho_so && $program->han_nop_ho_so->format('Y-m-d') < $this->today())) {
                    throw ValidationException::withMessages(['chuong_trinh_truong_id' => 'Chương trình/trường phải công khai, danh mục còn hoạt động và chưa hết hạn nộp.']);
                }
                if ($file->dangKyTruong()->where('chuong_trinh_truong_id', $program->id)->lockForUpdate()->first(['id'])) {
                    QuyenDangKyTruong::loi('Chương trình đã được đăng ký trong hồ sơ này, kể cả đăng ký đã rút.');
                }
                $registration = $file->dangKyTruong()->create(['chuong_trinh_truong_id' => $program->id,
                    'trang_thai' => 'CHUAN_BI', 'ghi_chu' => $data['ghi_chu'] ?? null,
                    'nguoi_tao_id' => $request->user()->id, 'nguoi_cap_nhat_id' => $request->user()->id]);
                $registration->lichSu()->create(['su_kien' => 'TAO', 'trang_thai_truoc' => null,
                    'trang_thai_sau' => 'CHUAN_BI', 'nguoi_thuc_hien_id' => $request->user()->id]);

                return $registration;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            QuyenDangKyTruong::loi('Chương trình vừa được đăng ký. Vui lòng tải lại danh sách.');
        }

        return $this->ok(new DangKyTruongResource($registration->load(self::QUAN_HE)), 'Đã thêm đăng ký trường.', 201);
    }

    public function show(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $registration = $file->dangKyTruong()->with(self::QUAN_HE)->withMax('lichSu', 'id')->findOrFail($dangKy);

        return $this->ok(new DangKyTruongResource($registration), 'Chi tiết đăng ký trường.');
    }

    public function rut(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        if (\App\Support\Buoc02::ready()) QuyenDangKyTruong::loi('Điều chỉnh lựa chọn tại Bước 02 để giữ đúng ưu tiên và lịch sử duyệt.');
        $snapshot = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $snapshot->dangKyTruong()->findOrFail($dangKy);
        $data = $this->validateWrite($request, ['ly_do' => ['required', 'string', 'max:4000']]);
        $reason = trim($data['ly_do']);
        if ($reason === '') {
            throw ValidationException::withMessages(['ly_do' => 'Vui lòng nhập lý do rút đăng ký.']);
        }
        $registration = DB::transaction(function () use ($request, $snapshot, $dangKy, $reason) {
            $file = $this->khoaHoSo($snapshot);
            QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
            $registration = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();
            if ($file->chuong_trinh_truong_id === $registration->chuong_trinh_truong_id) {
                QuyenDangKyTruong::loi('Đăng ký đang gắn với lựa chọn trường của hồ sơ. ADMIN phải bỏ hoặc đổi lựa chọn trước.');
            }
            if ($registration->trang_thai !== 'CHUAN_BI') {
                QuyenDangKyTruong::loi('Chỉ được rút đăng ký đang chuẩn bị. Trạng thái đã thay đổi; vui lòng tải lại.');
            }
            $registration->fill(['trang_thai' => 'RUT', 'ngay_rut' => now(), 'ly_do_rut' => $reason,
                'nguoi_cap_nhat_id' => $request->user()->id])->save();
            $registration->lichSu()->create(['su_kien' => 'RUT', 'trang_thai_truoc' => 'CHUAN_BI',
                'trang_thai_sau' => 'RUT', 'ly_do' => $reason, 'nguoi_thuc_hien_id' => $request->user()->id]);

            return $registration;
        }, 3);

        return $this->ok(new DangKyTruongResource($registration->load(self::QUAN_HE)), 'Đã rút đăng ký; lịch sử được giữ nguyên.');
    }

    public function lichSu(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        $file = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $registration = $file->dangKyTruong()->findOrFail($dangKy);
        $filters = $this->filters($request);
        if (\App\Support\GiayToBoSung::ready()) return $this->ok(\App\Support\GiayToBoSung::registrationHistory($registration, $request), 'Lịch sử đăng ký trường.');
        $page = $registration->lichSu()->whereIn('su_kien', \App\Models\LichSuDangKyTruong::LEGACY_VIEW_EVENTS)->with(['nguoiThucHien.nhanVien','nguoiThucHien.hocSinh'])->orderByDesc('id')->paginate($filters['per_page'] ?? 15);
        $internal = $request->user()->role !== 'STUDENT';

        return $this->ok(['items' => $page->getCollection()->map(fn ($event) => [
            ...$event->only(['id', 'su_kien', 'trang_thai_truoc', 'trang_thai_sau', 'created_at']),
            'su_kien' => $event->legacyEvent(),
            'ngay_phong_van' => $event->ngay_phong_van?->toISOString(),
            'ngay_nop_thuc_te' => $event->ngay_nop_thuc_te?->toISOString(),
            'ngay_ket_qua' => $event->ngay_ket_qua?->toISOString(),
            'noi_dung_ket_qua' => $event->noi_dung_ket_qua,
            'nguoi_thuc_hien' => $internal ? \App\Support\NhatKyHoSo::actor($event->nguoiThucHien) : 'HP',
            ...($internal ? $event->only(['ly_do', 'nguoi_thuc_hien_id']) : []),
        ]), 'pagination' => $this->pagination($page)], 'Lịch sử đăng ký trường.');
    }

    private function khoaHoSo(HoSoDuHoc $snapshot): HoSoDuHoc
    {
        HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();

        return HoSoDuHoc::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
    }

    private function chuongTrinhHopLe(): Builder
    {
        return ChuongTrinhTruong::where('trang_thai', 'CONG_KHAI')
            ->whereHas('truong', fn ($q) => $q->where('trang_thai', 'CONG_KHAI')
                ->whereHas('khuVuc', fn ($q) => $q->where('trang_thai', 'HOAT_DONG')))
            ->whereHas('heDuHoc', fn ($q) => $q->where('trang_thai', 'HOAT_DONG'))
            ->whereDoesntHave('nganhHoc', fn ($q) => $q->where('trang_thai', '<>', 'HOAT_DONG'))
            ->where(fn ($q) => $q->whereNull('han_nop_ho_so')->orWhere('han_nop_ho_so', '>=', $this->today()));
    }

    private function today(): string
    {
        return now('Asia/Ho_Chi_Minh')->toDateString();
    }

    private function validateWrite(Request $request, array $rules): array
    {
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $key) {
            $rules[$key] = ['missing'];
        }

        return $request->validate($rules, ['required' => 'Vui lòng nhập :attribute.', 'missing' => 'Không được gửi :attribute qua thao tác này.']);
    }

    private function filters(Request $request): array
    {
        return $request->validate(['search' => ['nullable', 'string', 'max:255'], 'buoc_04'=>['sometimes','boolean'],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
    }

    private function pattern(string $search): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
    }

    private function fileData(HoSoDuHoc $file): array
    {
        return [...$file->only(['id', 'ma_ho_so', 'trang_thai']), 'ho_ten' => $file->hocSinh->ho_ten];
    }

    private function pagination($page): array
    {
        return ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()];
    }

    private function ok(mixed $data, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message, 'data' => $data], $status);
    }
}
