<?php

namespace App\Support;

use App\Models\NguoiDung;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class XacNhanNopTruong
{
    public static function submit(NguoiDung $user, string $hoSo, string $dangKy, array $data): array
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        if (GiayToBoSung::ready()) {
            QuyenDangKyTruong::hoSo($user)->findOrFail($hoSo)->dangKyTruong()->findOrFail($dangKy);
            abort(410, 'Nộp theo checklist đã ngừng sử dụng. Ghi nhận nộp hồ sơ tại Bước 04; gửi bổ sung tại Bước 03.');
        }

        return DB::transaction(function () use ($user, $hoSo, $dangKy, $data) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $registration = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();
            $requestHash = RaSoatNopTruong::hash([$user->id, $data]);
            $existing = $registration->lanNop()->where('ma_chong_trung', $data['ma_chong_trung'])->lockForUpdate()->first();
            if ($existing) {
                if (! hash_equals($existing->hash_request, $requestHash)) {
                    QuyenDangKyTruong::loi('Mã chống gửi trùng đã dùng cho nội dung khác.');
                }

                return [$existing, true];
            }
            $review = RaSoatNopTruong::inspect($file, $registration);
            app(DieuKienNopSauBuoc03::class)->check($file, $data['nop_luc']);
            app(DieuKienNopBuoc02::class)->check($file, $registration, $data['nop_luc'], $data['ghi_chu_noi_bo'] ?? null, true, (bool) ($data['xac_nhan_ngoai_lich'] ?? false));
            if (! hash_equals($review['ma_ra_soat'], $data['ma_ra_soat'])) {
                QuyenDangKyTruong::loi('Dữ liệu đã thay đổi sau rà soát. Hãy tải lại và kiểm tra trước khi xác nhận.');
            }
            if (! $review['du_dieu_kien'] || $review['loai'] !== $data['loai']) {
                QuyenDangKyTruong::loi('Chưa đủ điều kiện xác nhận lần nộp. Hãy rà soát lại checklist.');
            }
            $date = CarbonImmutable::parse($data['nop_luc'])->utc();
            $last = $registration->lanNop()->orderByDesc('so_lan_nop')->lockForUpdate()->first();
            if ($date->isFuture() || $date->lt($registration->created_at) || ($last && $date->lt($last->nop_luc))) {
                throw ValidationException::withMessages(['nop_luc' => 'Thời điểm nộp thực tế phải từ lúc tạo đăng ký/lần nộp trước đến hiện tại.']);
            }
            $submission = $registration->lanNop()->create(['so_lan_nop' => ($last?->so_lan_nop ?? 0) + 1, 'loai' => $data['loai'],
                'nguoi_xac_nhan_id' => $user->id, 'nop_luc' => $date, 'ma_chong_trung' => $data['ma_chong_trung'],
                'hash_request' => $requestHash, 'hash_noi_dung' => $review['hash_noi_dung'], 'ghi_chu_noi_bo' => $data['ghi_chu_noi_bo'] ?? null]);
            foreach ($review['snapshots'] as $snapshot) {
                $submission->chiTiet()->create(['dang_ky_truong_id' => $registration->id, 'yeu_cau_giay_to_truong_id' => $snapshot['id'],
                    'phien_ban_giay_to_id' => $snapshot['phien_ban_duoc_chon_id'], 'trang_thai' => $snapshot['trang_thai'], 'snapshot' => $snapshot]);
            }
            $old = $registration->trang_thai;
            if ($data['loai'] === 'LAN_DAU') {
                $registration->fill(['trang_thai' => 'DA_NOP', 'ngay_nop' => $date, 'chot_giay_to_luc' => now(), 'nguoi_chot_giay_to_id' => $user->id, 'nguoi_cap_nhat_id' => $user->id])->save();
            }
            $registration->lichSu()->create(['su_kien' => $last ? 'NOP_BO_SUNG' : 'NOP_LAN_DAU', 'trang_thai_truoc' => $old,
                'trang_thai_sau' => $registration->trang_thai, 'nguoi_thuc_hien_id' => $user->id, 'lan_nop_id' => $submission->id, 'ly_do' => $data['ghi_chu_noi_bo'] ?? null]);

            return [$submission, false];
        }, 3);
    }

    public static function feedback(NguoiDung $user, string $hoSo, string $dangKy, string $lanNop, array $data): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        if (GiayToBoSung::ready()) {
            QuyenDangKyTruong::hoSo($user)->findOrFail($hoSo)->dangKyTruong()->findOrFail($dangKy);
            abort(410, 'Tạo và xử lý yêu cầu bổ sung tại Bước 03. Lịch sử checklist vẫn được giữ.');
        }
        DB::transaction(function () use ($user, $hoSo, $dangKy, $lanNop, $data) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $registration = $file->dangKyTruong()->whereKey($dangKy)->lockForUpdate()->firstOrFail();
            $submission = $registration->lanNop()->whereKey($lanNop)->lockForUpdate()->firstOrFail();
            $review = RaSoatNopTruong::inspect($file, $registration);
            if (! hash_equals($review['ma_ra_soat'], $data['ma_ra_soat']) || $review['lan_nop_moi_nhat_id'] !== $submission->id || ! in_array($registration->trang_thai, ['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'], true)) {
                QuyenDangKyTruong::loi('Dữ liệu/lần nộp đã thay đổi hoặc đăng ký không nhận phản hồi. Hãy tải lại.');
            }
            $date = CarbonImmutable::parse($data['phan_hoi_luc'])->utc();
            if ($date->isFuture() || $date->lt($submission->nop_luc)) {
                throw ValidationException::withMessages(['phan_hoi_luc' => 'Phản hồi phải từ thời điểm nộp đến hiện tại.']);
            }
            foreach ($data['yeu_cau_bo_sung_ids'] as $id) {
                $doc = $registration->yeuCauGiayTo()->whereKey($id)->lockForUpdate()->firstOrFail();
                XuLyYeuCauGiayTo::act($user, $hoSo, $dangKy, (string) $doc->id, ['thao_tac' => 'YEU_CAU_BO_SUNG',
                    'phien_ban_cap_nhat' => (int) $doc->lichSu()->orderByDesc('id')->lockForUpdate()->first()?->id,
                    'noi_dung' => $data['noi_dung_phan_hoi']]);
            }
            $registration->lichSu()->create(['su_kien' => 'PHAN_HOI_TRUONG', 'trang_thai_truoc' => $registration->trang_thai,
                'trang_thai_sau' => $registration->trang_thai, 'nguoi_thuc_hien_id' => $user->id, 'lan_nop_id' => $submission->id,
                'phan_hoi' => $data['phan_hoi'], 'phan_hoi_luc' => $date, 'noi_dung_phan_hoi' => $data['noi_dung_phan_hoi'],
                'yeu_cau_bo_sung_ids' => $data['yeu_cau_bo_sung_ids'], 'ly_do' => $data['ghi_chu_noi_bo'] ?? null]);
        }, 3);
    }
}
