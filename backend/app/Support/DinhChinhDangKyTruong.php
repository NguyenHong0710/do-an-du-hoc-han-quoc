<?php

namespace App\Support;

use App\Models\DangKyTruong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DinhChinhDangKyTruong
{
    public static function ready(): bool
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            return str_contains(DB::table('sqlite_master')->where('type', 'table')->where('name', 'lich_su_dang_ky_truong')->value('sql') ?? '', 'chk_lich_su_dang_ky_truong_correction');
        }
        return DB::table('information_schema.TABLE_CONSTRAINTS')->whereRaw('CONSTRAINT_SCHEMA = DATABASE()')
            ->where('TABLE_NAME', 'lich_su_dang_ky_truong')->where('CONSTRAINT_NAME', 'chk_lich_su_dang_ky_truong_correction')->where('CONSTRAINT_TYPE', 'CHECK')->exists();
    }

    // Caller holds student -> dossier -> registration locks and has checked role,
    // assignment, active dossier, approval and the latest immutable history ID.
    public static function apply(HoSoDuHoc $file, DangKyTruong $row, NguoiDung $user, array $data): void
    {
        $old = $row->trang_thai;
        $terminal = in_array($old, ['DAU', 'TRUOT'], true);
        $next = $old === 'CHO_PHONG_VAN' && $data['trang_thai'] === 'DA_NOP' ? $old : $data['trang_thai'];
        if (!in_array($old, ['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'], true)
            || ($terminal && !in_array($next, ['DAU', 'TRUOT'], true))) {
            QuyenDangKyTruong::loi('Không đưa kết quả đã ghi nhận về trạng thái chưa có kết quả.');
        }
        if (!$row->ngay_nop || $row->ngay_nop->isFuture() || $row->ngay_rut
            || ($terminal ? !$row->ngay_ket_qua || !trim($row->noi_dung_ket_qua ?? '') : $row->ngay_ket_qua || $row->noi_dung_ket_qua)) {
            QuyenDangKyTruong::loi('Dữ liệu cũ không đầy đủ hoặc không nhất quán; cần rà soát trước khi đính chính.');
        }
        $submitted = isset($data['ngay_nop']) ? CarbonImmutable::parse($data['ngay_nop'])->utc() : CarbonImmutable::instance($row->ngay_nop);
        $result = in_array($next, ['DAU', 'TRUOT'], true) ? CarbonImmutable::parse($data['ngay_ket_qua'])->utc() : null;
        $submissionChanged = !$submitted->equalTo($row->ngay_nop);
        $resultChanged = $next !== $old || ($result && (!$row->ngay_ket_qua || !$result->equalTo($row->ngay_ket_qua)));
        if (!$submissionChanged && !$resultChanged) QuyenDangKyTruong::loi('Thông tin không thay đổi; không tạo lịch sử trùng.');
        if (($submissionChanged || $terminal) && !self::ready()) {
            QuyenDangKyTruong::loi('Chức năng đính chính đang chờ triển khai ràng buộc lịch sử. Dữ liệu đã lưu được giữ nguyên.', 503);
        }
        if ($submitted->isFuture()) self::invalid('ngay_nop', 'Ngày nộp thực tế không được ở tương lai.');
        if ($result && ($result->isFuture() || $result->lt($submitted))) self::invalid('ngay_ket_qua', 'Ngày kết quả phải từ ngày nộp đến hiện tại.');
        if ($next === 'TRUOT' && $old === 'DAU' && $file->chuong_trinh_truong_id === $row->chuong_trinh_truong_id) {
            QuyenDangKyTruong::loi('Trường này đang được chọn chính thức. Admin cần xử lý lựa chọn trường chính thức trước khi đổi thành Trượt.');
        }
        if ($submissionChanged) {
            // Date correction cannot bypass the original submission prerequisites.
            app(DieuKienNopSauBuoc03::class)->check($file, $submitted->toIso8601String());
            if (!$row->xet_duyet_luc || $submitted->lt($row->xet_duyet_luc)) self::invalid('ngay_nop', 'Ngày nộp không được trước ngày phê duyệt trường.');
            if ($row->ngay_phong_van && $submitted->gt($row->ngay_phong_van)) self::invalid('ngay_nop', 'Ngày nộp không được sau mốc xử lý đã lưu của trường.');
            if (GiayToBoSung::ready() && $row->yeuCauGiayTo()->whereNotNull('ngay_yeu_cau_bo_sung')->where('ngay_yeu_cau_bo_sung', '<', $submitted)->exists()) {
                self::invalid('ngay_nop', 'Ngày nộp không được sau ngày trường đã yêu cầu bổ sung.');
            }
        }
        $before = self::snapshot($row);
        $row->ngay_nop = $submitted;
        $row->ngay_ket_qua = $result;
        if ($next !== $old && $result) $row->noi_dung_ket_qua = $next === 'DAU' ? 'Đã đậu' : 'Trượt';
        $row->trang_thai = $next;
        $row->nguoi_cap_nhat_id = $user->id;
        $row->save();
        $reason = 'Cập nhật Bước 04: '.json_encode(['truoc' => $before, 'sau' => self::snapshot($row)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($submissionChanged) $row->lichSu()->create(['su_kien' => 'GHI_NHAN_NOP_THU_CONG', 'trang_thai_truoc' => $old,
            'trang_thai_sau' => $old, 'ngay_nop_thuc_te' => $submitted, 'nguoi_thuc_hien_id' => $user->id, 'ly_do' => $reason]);
        if ($resultChanged) $row->lichSu()->create(['su_kien' => 'CAP_NHAT_KET_QUA', 'trang_thai_truoc' => $old,
            'trang_thai_sau' => $next, 'ngay_phong_van' => $row->ngay_phong_van, 'ngay_ket_qua' => $result,
            'noi_dung_ket_qua' => $row->noi_dung_ket_qua, 'nguoi_thuc_hien_id' => $user->id, 'ly_do' => $reason]);
    }

    private static function snapshot(DangKyTruong $row): array
    {
        return ['trang_thai' => $row->trang_thai, 'ngay_nop' => $row->ngay_nop?->toIso8601String(),
            'ngay_ket_qua' => $row->ngay_ket_qua?->toIso8601String(), 'noi_dung_ket_qua' => $row->noi_dung_ket_qua];
    }

    private static function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
