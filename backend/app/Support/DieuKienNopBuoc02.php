<?php

namespace App\Support;

use App\Models\DangKyTruong;
use App\Models\HoSoDuHoc;

class DieuKienNopBuoc02
{
    // Caller holds dossier lock, shared with every choice/submission writer.
    public function check(HoSoDuHoc $file, DangKyTruong $row, ?string $submittedAt = null, ?string $reason = null, bool $enforceOrderReason = false, bool $scheduleConfirmed = false, bool $checkSchedule = true): void
    {
        Buoc02::requireReady();
        if ($row->ket_thuc_theo_duoi_luc) QuyenDangKyTruong::loi('Đăng ký đã ngừng theo đuổi; không được ghi nhận lần nộp mới.');
        // Historical submissions remain usable without inventing retrospective approval.
        if ($row->ngay_nop !== null && $row->trang_thai !== 'CHUAN_BI') {
            if ($checkSchedule && $submittedAt !== null) LichTuyenSinh::check($row->chuongTrinhTruong()->sharedLock()->firstOrFail(), $reason, $scheduleConfirmed);
            return;
        }
        Buoc02::requireReception($file);
        if ($row->trang_thai_phe_duyet !== 'DA_DUYET' || ! $row->xet_duyet_luc || ! $row->nguoi_xet_duyet_id || ! $row->thu_tu_uu_tien) {
            QuyenDangKyTruong::loi('Trường chưa được phê duyệt tại Bước 02.');
        }
        if ($submittedAt && \Carbon\CarbonImmutable::parse($submittedAt)->lt($row->xet_duyet_luc)) QuyenDangKyTruong::loi('Thời điểm nộp không được trước lần phê duyệt hiện hành.');
        if ($checkSchedule && $submittedAt !== null) LichTuyenSinh::check($row->chuongTrinhTruong()->sharedLock()->firstOrFail(), $reason, $scheduleConfirmed);
        if ($enforceOrderReason && trim($reason ?? '') === '' && $file->dangKyTruong()
            ->where('trang_thai_phe_duyet', 'DA_DUYET')->where('trang_thai', 'CHUAN_BI')
            ->whereNull('ngay_nop')->whereNull('ket_thuc_theo_duoi_luc')
            ->where('thu_tu_uu_tien', '<', $row->thu_tu_uu_tien)->sharedLock()->first(['id'])) {
            QuyenDangKyTruong::loi('Cần ghi lý do nộp khác thứ tự đăng ký của học viên. Thứ tự ban đầu được giữ nguyên.');
        }
    }
}
