<?php

namespace App\Http\Controllers;

use App\Http\Requests\CapNhatTrangThaiHoSoDuHocRequest;
use App\Http\Requests\LuuHoSoDuHocRequest;
use App\Http\Resources\HoSoDuHocResource;
use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Models\NhanVien;
use App\Support\KhoiTaoHoSoDuHoc;
use App\Support\PhienBanThongTinHoSo;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class HoSoDuHocController extends Controller
{
    private const QUAN_HE = ['hocSinh.nguoiDung', 'nhanVien.nguoiDung', 'chuongTrinhTruong'];

    private const DANG_MO = ['DANG_XU_LY', 'TAM_DUNG'];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:255'],
            'trang_thai' => ['nullable', Rule::in(['DANG_XU_LY', 'TAM_DUNG', 'DA_DONG', 'DA_HUY'])],
            'page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,100']]);
        $query = HoSoDuHoc::with(self::QUAN_HE)->withCount(['giayToHoSo', 'tienDoHoSo']);
        if (trim($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], trim($filters['search'])).'%';
            $query->where(fn ($q) => $q->whereRaw("ma_ho_so LIKE ? ESCAPE '!'", [$search])
                ->orWhereHas('hocSinh', fn ($q) => $q->whereRaw("ho_ten LIKE ? ESCAPE '!'", [$search])
                    ->orWhereHas('nguoiDung', fn ($q) => $q->whereRaw("email LIKE ? ESCAPE '!'", [$search]))));
        }
        if ($filters['trang_thai'] ?? null) {
            $query->where('trang_thai', $filters['trang_thai']);
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'message' => 'Danh sách hồ sơ du học.', 'data' => [
            'items' => HoSoDuHocResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(HoSoDuHoc::findOrFail($id), 'Chi tiết hồ sơ du học.');
    }

    public function store(LuuHoSoDuHocRequest $request): JsonResponse
    {
        $data = $request->validated();
        try {
            $file = DB::transaction(function () use ($data) {
                [$stages, $documents] = KhoiTaoHoSoDuHoc::danhMuc();
                $student = HocSinh::whereKey($data['hoc_sinh_id'])->lockForUpdate()->firstOrFail();
                $account = $student->nguoiDung()->sharedLock()->firstOrFail();
                if ($account->role !== 'STUDENT') {
                    throw ValidationException::withMessages(['hoc_sinh_id' => 'Phải chọn hồ sơ học sinh gắn tài khoản STUDENT.']);
                }
                $this->kiemTraHoSoDangMo($student->id);
                $this->kiemTraNhanVien($data['nhan_vien_id']);
                $now = now();
                $file = HoSoDuHoc::create(['ma_ho_so' => KhoiTaoHoSoDuHoc::maHoSo($now->format('Y')),
                    'hoc_sinh_id' => $student->id, 'nhan_vien_id' => $data['nhan_vien_id'],
                    'ngay_bat_dau' => $now->toDateString(), 'trang_thai' => 'DANG_XU_LY', 'ghi_chu' => $data['ghi_chu'] ?? null]);
                KhoiTaoHoSoDuHoc::duLieuCon($file, $stages, $documents);

                return $file;
            }, 3);
        } catch (UniqueConstraintViolationException $exception) {
            $this->xungDot('Mã hồ sơ vừa được sử dụng. Vui lòng tải lại danh sách trước khi thử tạo lại.');
        }

        return $this->response($file->refresh(), 'Tạo hồ sơ du học thành công.', 201);
    }

    public function update(LuuHoSoDuHocRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        try {
            $file = DB::transaction(function () use ($data, $id, $request) {
                $file = $this->khoaHoSo($id);
                if ($file->trang_thai === 'DA_HUY') {
                    $this->xungDot('Hồ sơ đã hủy chỉ được tra cứu, không thể chỉnh sửa.');
                }
                // Current locking read, not the pre-lock REPEATABLE READ snapshot.
                $latestNote = (int) $file->ghiChuHoSo()->orderByDesc('id')->lockForUpdate()->value('id');
                if (! hash_equals(PhienBanThongTinHoSo::token($file, $latestNote), $data['ma_cap_nhat'])) {
                    $this->xungDot('Thông tin hồ sơ đã thay đổi. Hãy tải lại hồ sơ và kiểm tra dữ liệu mới trước khi lưu.');
                }
                if (array_key_exists('nhan_vien_id', $data)) {
                    $this->kiemTraNhanVien($data['nhan_vien_id']);
                    $file->nhan_vien_id = $data['nhan_vien_id'];
                }
                if (array_key_exists('ghi_chu', $data)) {
                    $file->ghi_chu = $data['ghi_chu'];
                }
                if ($file->isDirty(['nhan_vien_id', 'ghi_chu'])) {
                    $changes = [];
                    if ($file->isDirty('nhan_vien_id')) {
                        $changes[] = 'phân công nhân viên';
                    }
                    if ($file->isDirty('ghi_chu')) {
                        $changes[] = 'ghi chú tổng quát';
                    }
                    $file->save();
                    $file->ghiChuHoSo()->create(['nguoi_tao_id' => $request->user()->id,
                        'noi_dung' => 'Cập nhật thông tin hồ sơ: '.implode(', ', $changes).'.',
                        'cho_hoc_sinh_xem' => false]);
                }

                return $file;
            }, 3);
        } catch (QueryException $exception) {
            report($exception);

            return response()->json(['success' => false, 'message' => 'Không xác nhận được kết quả lưu. Hãy tải lại hồ sơ trước khi thử lại.', 'errors' => null], 503);
        }

        return $this->response($file, 'Đã cập nhật hồ sơ du học.');
    }

    public function capNhatTrangThai(CapNhatTrangThaiHoSoDuHocRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        $file = DB::transaction(function () use ($data, $id, $request) {
            $file = $this->khoaHoSo($id);
            if ($file->trang_thai !== $data['trang_thai_hien_tai']) {
                $this->xungDot('Trạng thái hồ sơ đã thay đổi. Vui lòng tải lại trước khi thao tác.');
            }
            $next = $data['trang_thai'];
            $old = $file->trang_thai;
            if ($next === $old) {
                return $file;
            }
            $allowed = ['DANG_XU_LY' => ['TAM_DUNG', 'DA_DONG', 'DA_HUY'],
                'TAM_DUNG' => ['DANG_XU_LY', 'DA_DONG', 'DA_HUY'], 'DA_DONG' => ['DANG_XU_LY'], 'DA_HUY' => []];
            if (! in_array($next, $allowed[$old], true)) {
                $this->xungDot('Không được chuyển trạng thái này. Hồ sơ đã hủy không thể mở lại.');
            }
            $reopening = $next === 'DANG_XU_LY';
            $reason = trim($data['ly_do'] ?? '');
            if (! $reopening && $reason === '') {
                throw ValidationException::withMessages(['ly_do' => 'Bắt buộc nhập lý do tạm dừng, đóng hoặc hủy hồ sơ.']);
            }
            if (in_array($next, self::DANG_MO, true)) {
                $this->kiemTraHoSoDangMo($file->hoc_sinh_id, $file->id);
            }
            if ($reopening) {
                $this->kiemTraNhanVien($file->nhan_vien_id);
            }
            $file->trang_thai = $next;
            $file->save();
            if ($reason !== '') {
                $file->ghiChuHoSo()->create(['nguoi_tao_id' => $request->user()->id,
                    'noi_dung' => ($reopening ? 'Mở lại hồ sơ từ '.$old : 'Chuyển hồ sơ từ '.$old.' sang '.$next).': '.$reason,
                    'cho_hoc_sinh_xem' => false]);
            }

            return $file;
        }, 3);

        return $this->response($file, 'Đã cập nhật trạng thái hồ sơ.');
    }

    private function khoaHoSo(string $id): HoSoDuHoc
    {
        $snapshot = HoSoDuHoc::findOrFail($id);
        // Serialize every writer for a student, including creation and reopening older files.
        HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();

        return HoSoDuHoc::whereKey($id)->lockForUpdate()->firstOrFail();
    }

    private function kiemTraHoSoDangMo(int $studentId, ?int $except = null): void
    {
        $query = HoSoDuHoc::where('hoc_sinh_id', $studentId)->whereIn('trang_thai', self::DANG_MO);
        if ($except !== null) {
            $query->whereKeyNot($except);
        }
        if ($query->lockForUpdate()->first(['id'])) {
            $this->xungDot('Học sinh đã có hồ sơ đang xử lý hoặc tạm dừng. Hãy sử dụng hồ sơ hiện có hoặc đóng/hủy trước.');
        }
    }

    private function kiemTraNhanVien(?int $id): void
    {
        $staff = $id ? NhanVien::whereKey($id)->lockForUpdate()->first() : null;
        $account = $staff?->nguoiDung()->lockForUpdate()->first();
        if (! $staff || ! $account || $staff->trang_thai !== 'DANG_LAM' || $account->role !== 'STAFF' || $account->trang_thai !== 'HOAT_DONG') {
            throw ValidationException::withMessages(['nhan_vien_id' => 'Phải chọn nhân viên đang làm việc, có tài khoản STAFF hoạt động.']);
        }
    }

    private function xungDot(string $message): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'errors' => null], 409));
    }

    private function response(HoSoDuHoc $file, string $message, int $status = 200): JsonResponse
    {
        $file->load([...self::QUAN_HE, 'ghiChuHoSo' => fn ($q) => $q->orderByDesc('id'), 'ghiChuHoSo.nguoiTao'])
            ->loadCount(['giayToHoSo', 'tienDoHoSo']);

        return response()->json(['success' => true, 'message' => $message, 'data' => new HoSoDuHocResource($file)], $status);
    }
}
