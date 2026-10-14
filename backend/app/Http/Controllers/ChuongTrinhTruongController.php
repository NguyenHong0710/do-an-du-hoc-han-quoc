<?php

namespace App\Http\Controllers;

use App\Http\Requests\LuuChuongTrinhTruongRequest;
use App\Http\Resources\ChuongTrinhTruongResource;
use App\Models\ChuongTrinhTruong;
use App\Models\HeDuHoc;
use App\Models\NganhHoc;
use App\Models\Truong;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ChuongTrinhTruongController extends Controller
{
    private const TO_HOP = ['truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc'];

    private const QUAN_HE = ['truong', 'heDuHoc', 'nganhHoc'];

    private const THANG_NHAP_HOC = [
        'D4-1' => [3, 6, 9, 12],
        'D2-1' => [3, 6, 9],
        'D2-2' => [3, 6, 9],
        'D2-3' => [3, 9],
    ];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'search' => ['nullable', 'string', 'max:255'],
            'trang_thai' => ['nullable', Rule::in(['NHAP', 'CONG_KHAI', 'AN'])],
            'truong_id' => ['nullable', 'integer', 'exists:truong,id'],
            'he_du_hoc_id' => ['nullable', 'integer', 'exists:he_du_hoc,id'],
            'nganh_hoc_id' => ['nullable', 'integer', 'exists:nganh_hoc,id'],
            'nam_tuyen_sinh' => ['nullable', 'integer', 'between:1900,9999'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = ChuongTrinhTruong::with(self::QUAN_HE)->withExists(['hoSoDuHoc', 'dangKyTruong']);
        if (($filters['search'] ?? '') !== '') {
            $search = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $filters['search']).'%';
            $query->where(fn ($query) => $query->whereRaw("ma_chuong_trinh LIKE ? ESCAPE '!'", [$search])
                ->orWhereRaw("ten_chuong_trinh LIKE ? ESCAPE '!'", [$search]));
        }
        if (isset($filters['trang_thai'])) {
            $query->where('trang_thai', $filters['trang_thai']);
        }
        foreach (['truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['nganh_hoc_id'])) {
            $query->whereHas('nganhHoc', fn ($query) => $query->where('nganh_hoc.id', $filters['nganh_hoc_id']));
        }
        $page = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json(['success' => true, 'message' => 'Danh sách chương trình trường.', 'data' => [
            'items' => ChuongTrinhTruongResource::collection($page->getCollection())->resolve($request),
            'pagination' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(),
                'total' => $page->total(), 'last_page' => $page->lastPage()],
        ]]);
    }

    public function show(string $id): JsonResponse
    {
        return $this->response(ChuongTrinhTruong::findOrFail($id), 'Thông tin chương trình trường.');
    }

    public function store(LuuChuongTrinhTruongRequest $request): JsonResponse
    {
        return $this->save($request, null);
    }

    public function update(LuuChuongTrinhTruongRequest $request, string $id): JsonResponse
    {
        return $this->save($request, $id);
    }

    private function save(LuuChuongTrinhTruongRequest $request, ?string $id): JsonResponse
    {
        $data = $request->safe()->except('nganh_hoc_ids');
        $industryIds = $request->has('nganh_hoc_ids') ? array_map('intval', $request->validated('nganh_hoc_ids')) : null;
        if ($industryIds !== null) {
            sort($industryIds, SORT_NUMERIC);
        }
        $snapshot = $id !== null ? ChuongTrinhTruong::findOrFail($id) : null;
        $schoolIds = array_unique(array_filter([$snapshot?->truong_id, $data['truong_id'] ?? null]));
        sort($schoolIds, SORT_NUMERIC);

        try {
            $chuongTrinh = DB::transaction(function () use ($data, $industryIds, $id, $snapshot, $schoolIds) {
                // All program writers must lock the same parent schools, in ascending order.
                foreach ($schoolIds as $schoolId) {
                    $school = Truong::whereKey($schoolId)->lockForUpdate()->firstOrFail();
                    if ($id === null && $school->trang_thai === 'AN') {
                        throw ValidationException::withMessages(['truong_id' => 'Không tạo chương trình mới cho trường đang ẩn.']);
                    }
                }
                $chuongTrinh = $id !== null ? ChuongTrinhTruong::whereKey($id)->lockForUpdate()->firstOrFail() : new ChuongTrinhTruong;
                if ($snapshot && $snapshot->truong_id !== $chuongTrinh->truong_id) {
                    throw ValidationException::withMessages(['truong_id' => 'Chương trình vừa được chuyển trường. Vui lòng tải lại và thử lại.']);
                }
                $oldIndustryIds = $id !== null ? $chuongTrinh->nganhHoc()->orderBy('nganh_hoc.id')->pluck('nganh_hoc.id')->all() : [];
                $nextIndustryIds = $industryIds ?? $oldIndustryIds;
                $industriesChanged = $nextIndustryIds !== $oldIndustryIds;
                $oldSystemId = $chuongTrinh->he_du_hoc_id;
                $chuongTrinh->fill($data);
                // Recheck the resulting locked row, including conditions omitted from PUT.
                if (trim($chuongTrinh->dieu_kien_khac ?? '') !== '') {
                    $chuongTrinh->can_danh_gia_thu_cong = true;
                }
                $system = HeDuHoc::whereKey($chuongTrinh->he_du_hoc_id)->lockForUpdate()->firstOrFail();
                if (($id === null || $oldSystemId !== $chuongTrinh->he_du_hoc_id) && $system->trang_thai !== 'HOAT_DONG') {
                    throw ValidationException::withMessages(['he_du_hoc_id' => 'Chỉ chọn hệ đang hoạt động.']);
                }
                // Preserve existing intake months when neither system nor month changes.
                // Validate the resulting locked row, including values omitted from partial PUT.
                if ($id === null || $chuongTrinh->isDirty(['he_du_hoc_id', 'thang_nhap_hoc'])) {
                    $months = self::THANG_NHAP_HOC[$system->ma_he] ?? [];
                    if (! in_array($chuongTrinh->thang_nhap_hoc, $months, true)) {
                        $message = $months
                            ? 'Hệ '.$system->ma_he.' chỉ tuyển sinh vào tháng '.implode(' hoặc tháng ', $months).'.'
                            : 'Hệ '.$system->ma_he.' chưa có quy tắc tháng nhập học hiện hành. Vui lòng chọn hệ đang tuyển sinh để đổi tháng.';
                        throw ValidationException::withMessages(['thang_nhap_hoc' => $message]);
                    }
                }
                if ($system->ma_he === 'D4-1' && $nextIndustryIds !== []) {
                    throw ValidationException::withMessages(['nganh_hoc_ids' => 'Hệ D4-1 không được có ngành. Hãy gửi danh sách rỗng nếu muốn bỏ ngành khi đổi hệ.']);
                }
                $industries = NganhHoc::whereIn('id', $nextIndustryIds)->orderBy('id')->lockForUpdate()->get();
                if ($industries->count() !== count($nextIndustryIds)
                    || $industries->contains(fn ($nganh) => ! in_array($nganh->id, $oldIndustryIds, true) && $nganh->trang_thai !== 'HOAT_DONG')) {
                    throw ValidationException::withMessages(['nganh_hoc_ids' => 'Ngành mới chọn phải tồn tại và đang hoạt động.']);
                }
                $errors = LuuChuongTrinhTruongRequest::loiRangBuoc($chuongTrinh->getAttributes());
                if ($errors) {
                    throw ValidationException::withMessages($errors);
                }
                $dieuKien = ['truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc',
                    'gpa_toi_thieu', 'thang_diem_gpa', 'topik_toi_thieu', 'nam_tot_nghiep_tu', 'nam_tot_nghiep_den',
                    'khoang_trong_toi_da', 'hoc_phi_tu', 'hoc_phi_den', 'don_vi_tien', 'chu_ky_hoc_phi', 'dieu_kien_khac'];
                if ($id !== null && ($chuongTrinh->isDirty($dieuKien) || $industriesChanged) && $chuongTrinh->da_xac_minh_day_du
                    && ! (isset($data['nguon_du_lieu'], $data['ngay_xac_minh']) && ($data['da_xac_minh_day_du'] ?? false))) {
                    throw ValidationException::withMessages(['da_xac_minh_day_du' => 'Điều kiện đã thay đổi. Đặt chưa xác minh hoặc gửi lại xác nhận cùng nguồn và ngày xác minh.']);
                }
                if ($id !== null && ($chuongTrinh->isDirty(self::TO_HOP) || $industriesChanged)
                    && ($chuongTrinh->hoSoDuHoc()->lockForUpdate()->first(['id']) || $chuongTrinh->dangKyTruong()->lockForUpdate()->first(['id']))) {
                    throw ValidationException::withMessages(['truong_id' => 'Không đổi trường/hệ/ngành/kỳ của chương trình đã có hồ sơ hoặc đăng ký tham chiếu, kể cả đã rút.']);
                }

                $duplicate = ChuongTrinhTruong::query();
                foreach (self::TO_HOP as $field) {
                    // Include draft and hidden rows when enforcing the intake identity.
                    $duplicate->where($field, $chuongTrinh->getAttribute($field));
                }
                if ($id !== null) {
                    $duplicate->whereKeyNot($id);
                }
                if ($duplicate->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['truong_id' => 'Đã tồn tại chương trình cùng trường, hệ và kỳ tuyển sinh.']);
                }
                // Preserve legacy labels unless the intake identity actually changes.
                if ($id === null || $chuongTrinh->isDirty(self::TO_HOP)) {
                    $this->generateLabels($chuongTrinh, Truong::findOrFail($chuongTrinh->truong_id), $system);
                }
                $chuongTrinh->save();
                if ($industryIds !== null) {
                    $chuongTrinh->nganhHoc()->sync($industryIds);
                }

                return $chuongTrinh;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['ma_chuong_trinh' => 'Mã chương trình hoặc tổ hợp tuyển sinh đã tồn tại.']);
        }

        return $this->response($chuongTrinh->refresh(), $id === null ? 'Tạo chương trình thành công.' : 'Cập nhật chương trình thành công.', $id === null ? 201 : 200);
    }

    private function generateLabels(ChuongTrinhTruong $program, Truong $school, HeDuHoc $system): void
    {
        $schoolCode = preg_replace('/[^A-Z0-9_]/', '', strtoupper(Str::ascii($school->ma_truong))) ?: 'TRUONG'.$school->id;
        $systemCode = preg_replace('/[^A-Z0-9]/', '', strtoupper(Str::ascii($system->ma_he))) ?: 'HE'.$system->id;
        $month = sprintf('%02d', $program->thang_nhap_hoc);
        $tail = '_'.substr($systemCode, 0, 12).'_'.$program->nam_tuyen_sinh.'_'.$month;
        $sequence = 1;
        do {
            $suffix = $sequence === 1 ? '' : '_'.$sequence;
            $code = substr($schoolCode, 0, 50 - strlen($tail) - strlen($suffix)).$tail.$suffix;
            $exists = ChuongTrinhTruong::where('ma_chuong_trinh', $code)
                ->when($program->exists, fn ($query) => $query->whereKeyNot($program->id))->exists();
            $sequence++;
        } while ($exists);
        // The database unique index remains the final guard against concurrent collisions.
        $program->ma_chuong_trinh = $code;
        $nameSuffix = ' - '.$system->ma_he.' - Kỳ tháng '.$month.'/'.$program->nam_tuyen_sinh;
        $program->ten_chuong_trinh = Str::substr($school->ten_truong, 0, 255 - Str::length($nameSuffix)).$nameSuffix;
    }

    private function response(ChuongTrinhTruong $chuongTrinh, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message,
            'data' => new ChuongTrinhTruongResource($chuongTrinh->load(self::QUAN_HE)->loadExists(['hoSoDuHoc', 'dangKyTruong']))], $status);
    }
}
