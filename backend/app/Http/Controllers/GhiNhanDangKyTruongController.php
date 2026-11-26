<?php

namespace App\Http\Controllers;

use App\Http\Resources\DangKyTruongResource;
use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Support\CapNhatKetQuaTruong;
use App\Support\QuyenDangKyTruong;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GhiNhanDangKyTruongController extends Controller
{
    public function update(Request $request, string $hoSo, string $dangKy): JsonResponse
    {
        $snapshot = QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $snapshot->dangKyTruong()->findOrFail($dangKy);
        $date = ['date_format:Y-m-d\TH:i:sP'];
        $statusOnly = $request->boolean('chi_trang_thai');
        $rules = [
            'phien_ban_cap_nhat' => ['required', 'integer', 'min:1'],
            'trang_thai_hien_tai' => ['required', Rule::in(['CHUAN_BI', 'DA_NOP', 'CHO_PHONG_VAN'])],
            'trang_thai' => ['required', Rule::in(['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'])],
            'ngay_nop' => $request->input('trang_thai_hien_tai') === 'CHUAN_BI' ? ['required', ...$date] : ['missing'],
            'ly_do' => $request->input('trang_thai_hien_tai') === 'CHUAN_BI' ? ['nullable', 'string', 'max:4000'] : ['missing'],
            'xac_nhan_ngoai_lich' => $request->input('trang_thai_hien_tai') === 'CHUAN_BI' ? ['sometimes', 'boolean'] : ['missing'],
            'ngay_phong_van' => $request->input('trang_thai') === 'CHO_PHONG_VAN' ? ['required', ...$date] : ['missing'],
            'ngay_ket_qua' => in_array($request->input('trang_thai'), ['DAU', 'TRUOT'], true) ? ['required', ...$date] : ['missing'],
            'noi_dung_ket_qua' => in_array($request->input('trang_thai'), ['DAU', 'TRUOT'], true) ? ['required', 'string', 'max:4000'] : ['missing'],
        ];
        $rules['chi_trang_thai'] = ['sometimes', 'boolean'];
        if ($statusOnly) {
            $rules['trang_thai_hien_tai'] = ['required', Rule::in(['CHUAN_BI', 'DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'])];
            $rules['ngay_nop'] = $request->input('trang_thai_hien_tai') === 'CHUAN_BI' ? ['required', ...$date] : ['sometimes', 'required', ...$date];
            $rules['trang_thai'] = ['required', Rule::in(['DA_NOP', 'DAU', 'TRUOT'])];
            foreach (['ly_do', 'xac_nhan_ngoai_lich', 'ngay_phong_van', 'noi_dung_ket_qua'] as $field) {
                $rules[$field] = ['missing'];
            }
        }
        foreach (array_diff(array_keys($request->all()), array_keys($rules)) as $field) {
            $rules[$field] = ['missing'];
        }
        $data = $request->validate($rules, [
            'ngay_nop.required' => 'Cần nhập ngày giờ thực tế đã nộp hồ sơ cho trường. Nếu chưa biết, hãy xác minh trước khi cập nhật; hệ thống không tự điền ngày nộp.',
            'missing' => 'Không được gửi :attribute qua thao tác này.',
        ]);

        $registration = DB::transaction(function () use ($request, $snapshot, $dangKy, $data, $statusOnly) {
            HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();
            $file = HoSoDuHoc::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($request->user(), $file);
            $row = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();
            \App\Support\QuyTrinhTruong::guardLegacyWrite($file, $row);
            $latest = $row->lichSu()->orderByDesc('id')->lockForUpdate()->first();
            if ($row->trang_thai !== $data['trang_thai_hien_tai'] || (int) $data['phien_ban_cap_nhat'] !== $latest?->id) {
                QuyenDangKyTruong::loi('Đăng ký đã thay đổi. Hãy tải lại trước khi cập nhật; không ghi trùng hoặc ghi đè lịch sử.');
            }
            if ($statusOnly) {
                if ($row->trang_thai_phe_duyet !== 'DA_DUYET') QuyenDangKyTruong::loi('Trường chưa được phê duyệt tại Bước 02; hồ sơ cũ được giữ để tra cứu.');
                if ($row->ket_thuc_theo_duoi_luc) QuyenDangKyTruong::loi('Đăng ký đã ngừng theo đuổi; chỉ được xem.');
                if ($row->trang_thai === 'CHUAN_BI' && $data['trang_thai'] !== 'DA_NOP') {
                    throw ValidationException::withMessages(['trang_thai' => 'Ghi nhận đã nộp trước khi cập nhật kết quả trường.']);
                }
                if ($row->trang_thai === 'CHUAN_BI') {
                    $data['ly_do'] = 'Ghi nhận ngày nộp thực tế tại Bước 04.';
                } else {
                    \App\Support\DinhChinhDangKyTruong::apply($file, $row, $request->user(), $data);
                    return $row;
                }
            }
            if ($row->trang_thai === 'CHUAN_BI') {
                app(\App\Support\DieuKienNopSauBuoc03::class)->check($file, $data['ngay_nop']);
                app(\App\Support\DieuKienNopBuoc02::class)->check($file, $row, $data['ngay_nop'], $data['ly_do'] ?? null, !$statusOnly, (bool) ($data['xac_nhan_ngoai_lich'] ?? false), !$statusOnly);
                $clean = collect($row->only(['ngay_nop', 'chot_giay_to_luc', 'nguoi_chot_giay_to_id', 'ngay_phong_van', 'ngay_ket_qua', 'noi_dung_ket_qua', 'ngay_rut', 'ly_do_rut']))->every(fn ($v) => $v === null);
                if (! $clean || $row->lanNop()->exists()) {
                    QuyenDangKyTruong::loi('Đăng ký đã có thông tin nộp/kết quả cần rà soát. Không ghi đè dữ liệu hiện có.');
                }
                $submitted = CarbonImmutable::parse($data['ngay_nop'])->utc();
                // Historical facts may predate data entry; never substitute created_at or now().
                if ($submitted->isFuture()) {
                    throw ValidationException::withMessages(['ngay_nop' => 'Ngày nộp thực tế không được ở tương lai.']);
                }
                $row->fill(['trang_thai' => 'DA_NOP', 'ngay_nop' => $submitted, 'nguoi_cap_nhat_id' => $request->user()->id])->save();
                $row->lichSu()->create(['su_kien' => 'GHI_NHAN_NOP_THU_CONG', 'trang_thai_truoc' => 'CHUAN_BI',
                    'trang_thai_sau' => 'DA_NOP', 'ngay_nop_thuc_te' => $submitted, 'nguoi_thuc_hien_id' => $request->user()->id, 'ly_do' => trim($data['ly_do'] ?? '') ?: null]);
            } elseif ($data['trang_thai'] === 'DA_NOP') {
                QuyenDangKyTruong::loi('Ngày nộp đã được ghi nhận. Không sửa ngày nộp hoặc ghi lại sự kiện.');
            }
            if ($data['trang_thai'] !== 'DA_NOP') {
                CapNhatKetQuaTruong::apply($row, $request->user(), [...$data, 'trang_thai_hien_tai' => $row->trang_thai], $statusOnly);
            }

            return $row;
        }, 3);

        return response()->json(['success' => true, 'message' => 'Đã ghi nhận thông tin đăng ký trường.',
            'data' => new DangKyTruongResource($registration->load(['chuongTrinhTruong.truong', 'chuongTrinhTruong.heDuHoc']))]);
    }
}
