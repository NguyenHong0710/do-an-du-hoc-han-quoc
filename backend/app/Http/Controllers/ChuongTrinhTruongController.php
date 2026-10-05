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
use Illuminate\Validation\ValidationException;

class ChuongTrinhTruongController extends Controller
{
    private const TO_HOP = ['truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc'];

    private const QUAN_HE = ['truong', 'heDuHoc', 'nganhHoc'];

    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'truong_id' => ['nullable', 'integer', 'exists:truong,id'],
            'he_du_hoc_id' => ['nullable', 'integer', 'exists:he_du_hoc,id'],
            'nganh_hoc_id' => ['nullable', 'integer', 'exists:nganh_hoc,id'],
            'nam_tuyen_sinh' => ['nullable', 'integer', 'between:1900,9999'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);
        $query = ChuongTrinhTruong::with(self::QUAN_HE);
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
                    Truong::whereKey($schoolId)->lockForUpdate()->firstOrFail();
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
                $system = HeDuHoc::whereKey($chuongTrinh->he_du_hoc_id)->lockForUpdate()->firstOrFail();
                if (($id === null || $oldSystemId !== $chuongTrinh->he_du_hoc_id) && $system->trang_thai !== 'HOAT_DONG') {
                    throw ValidationException::withMessages(['he_du_hoc_id' => 'Chỉ chọn hệ đang hoạt động.']);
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
                if ($id !== null && ($chuongTrinh->isDirty(self::TO_HOP) || $industriesChanged) && $chuongTrinh->hoSoDuHoc()->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['truong_id' => 'Không đổi trường/hệ/ngành/kỳ của chương trình đã có hồ sơ tham chiếu.']);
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

    private function response(ChuongTrinhTruong $chuongTrinh, string $message, int $status = 200): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $message,
            'data' => new ChuongTrinhTruongResource($chuongTrinh->load(self::QUAN_HE))], $status);
    }
}
