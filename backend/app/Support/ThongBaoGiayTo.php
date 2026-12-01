<?php

namespace App\Support;

use App\Models\NguoiDung;
use App\Models\ThongBao;

class ThongBaoGiayTo
{
    public static function ready(): bool
    {
        return RequestSchema::remember(__METHOD__, fn () => RequestSchema::hasColumn('thong_bao', 'lich_su_giay_to_id'));
    }

    // Called inside the same transaction as the document/history change.
    public static function publish($file, $doc, $event, NguoiDung $actor, ?string $summary = null): void
    {
        if (!self::ready()) return; // Old schema stays usable pending deployment approval.
        $title = match ($event->su_kien) {
            'LUU_DANH_SACH' => 'HP cập nhật danh sách giấy tờ',
            'YEU_CAU_NOP' => 'HP yêu cầu nộp giấy tờ',
            'YEU_CAU_FILE' => 'HP yêu cầu nộp file scan',
            'YEU_CAU_BAN_GIAY' => 'HP yêu cầu nộp bản giấy',
            'TAI_LEN' => $actor->role === 'STUDENT' ? 'Có file chờ duyệt' : null,
            'DUYET' => 'Giấy tờ đã được duyệt',
            'TU_CHOI', 'YEU_CAU_BO_SUNG' => 'Giấy tờ cần bổ sung',
            default => null,
        };
        if ($title === null) return;
        $recipientId = $event->su_kien === 'TAI_LEN' ? $file->nhanVien?->nguoi_dung_id : $file->hocSinh?->nguoi_dung_id;
        $recipient = $recipientId ? NguoiDung::whereKey($recipientId)->where('trang_thai', 'HOAT_DONG')->first() : null;
        if (!$recipient || !QuyenDangKyTruong::hoSo($recipient)->whereKey($file->id)->exists()) return;
        if ($event->su_kien === 'TAI_LEN' && $recipient->role !== 'STAFF') return;
        if ($event->su_kien !== 'TAI_LEN' && $recipient->role !== 'STUDENT') return;
        ThongBao::firstOrCreate(['nguoi_nhan_id' => $recipient->id, 'lich_su_giay_to_id' => $event->id], [
            'ho_so_du_hoc_id' => $file->id, 'tieu_de' => $summary === null ? $title : 'Cập nhật giấy tờ Bước 03',
            'noi_dung' => $summary ?? ($event->su_kien === 'LUU_DANH_SACH' ? $event->noi_dung_cong_khai
                : $doc->loaiGiayTo->ten_loai.($event->noi_dung_cong_khai ? ': '.$event->noi_dung_cong_khai : '')), 'da_doc' => false,
        ]);
    }
}
