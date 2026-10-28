<?php

namespace App\Support;

use App\Models\DangKyTruong;
use App\Models\NguoiDung;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class CapNhatKetQuaTruong
{
    // Caller holds student -> dossier -> registration locks and checks write permission.
    public static function apply(DangKyTruong $row, NguoiDung $user, array $data, bool $statusOnly = false): void
    {
        $allowed = ['DA_NOP' => ['CHO_PHONG_VAN', 'DAU', 'TRUOT'], 'CHO_PHONG_VAN' => ['DAU', 'TRUOT']];
        if ($row->trang_thai !== $data['trang_thai_hien_tai'] || ! in_array($data['trang_thai'], $allowed[$row->trang_thai] ?? [], true)) {
            QuyenDangKyTruong::loi('Trạng thái đã thay đổi hoặc không được phép chuyển. Hãy tải lại đăng ký.');
        }
        if (! $row->ngay_nop || $row->ngay_nop->isFuture() || $row->ngay_ket_qua !== null || $row->noi_dung_ket_qua !== null) {
            QuyenDangKyTruong::loi('Dữ liệu nộp/kết quả không nhất quán. Không ghi đè; cần rà soát đăng ký.');
        }
        $old = $row->trang_thai;
        if ($data['trang_thai'] === 'CHO_PHONG_VAN') {
            if ($row->ngay_phong_van !== null) {
                QuyenDangKyTruong::loi('Đăng ký đã có lịch phỏng vấn. Không ghi đè lịch cũ.');
            }
            $date = CarbonImmutable::parse($data['ngay_phong_van'])->utc();
            if ($date->lt($row->ngay_nop)) {
                throw ValidationException::withMessages(['ngay_phong_van' => 'Lịch phỏng vấn không được trước ngày nộp.']);
            }
            $row->ngay_phong_van = $date;
        } else {
            $date = CarbonImmutable::parse($data['ngay_ket_qua'])->utc();
            $content = trim($data['noi_dung_ket_qua']);
            if ($date->isFuture() || $date->lt($row->ngay_nop)
                || (!$statusOnly && $old === 'CHO_PHONG_VAN' && (! $row->ngay_phong_van || $date->lt($row->ngay_phong_van)))) {
                throw ValidationException::withMessages(['ngay_ket_qua' => 'Ngày kết quả phải từ ngày nộp/phỏng vấn đến thời điểm hiện tại.']);
            }
            if ($content === '') {
                throw ValidationException::withMessages(['noi_dung_ket_qua' => 'Vui lòng nhập nội dung kết quả cho học sinh xem.']);
            }
            $row->ngay_ket_qua = $date;
            $row->noi_dung_ket_qua = $content;
        }
        $row->trang_thai = $data['trang_thai'];
        $row->nguoi_cap_nhat_id = $user->id;
        $row->save();
        $row->lichSu()->create(['su_kien' => 'CAP_NHAT_KET_QUA', 'trang_thai_truoc' => $old,
            'trang_thai_sau' => $row->trang_thai, 'nguoi_thuc_hien_id' => $user->id,
            'ngay_phong_van' => $row->ngay_phong_van, 'ngay_ket_qua' => $row->ngay_ket_qua, 'noi_dung_ket_qua' => $row->noi_dung_ket_qua,
            'ly_do' => $statusOnly ? 'Ghi nhận ngày kết quả thực tế tại Bước 04.' : null]);
    }
}
