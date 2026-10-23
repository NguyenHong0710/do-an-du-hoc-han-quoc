<?php

namespace App\Support;

use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class XacNhanDanhSachGiayTo
{
    public const MARKER = '[T3_REVIEW_V2] ';

    public const GROUPS = ['DAT', 'CHUA_NOP', 'CHO_KIEM_TRA', 'CAN_BO_SUNG', 'MIEN', 'CAN_KIEM_TRA'];

    // All callers hold the dossier lock; the result covers every page.
    public static function review(HoSoDuHoc $file, Collection $docs, NguoiDung $user): array
    {
        $internal = in_array($user->role, ['ADMIN', 'STAFF'], true);
        $items = $docs->map(fn ($doc) => self::classify($doc));
        $counts = array_fill_keys(self::GROUPS, 0);
        foreach ($items as $item) {
            $counts[$item['nhom']]++;
        }
        $paired = ($file->chot_giay_to_luc === null) === ($file->nguoi_chot_giay_to_id === null);
        $valid = $docs->isNotEmpty() && $counts['CAN_KIEM_TRA'] === 0 && $paired;
        $missing = $docs->count() - $counts['DAT'] - $counts['MIEN'];
        $eligible = $valid && $missing === 0;
        $allWaived = $docs->isNotEmpty() && $counts['MIEN'] === $docs->count();
        $saved = $file->chot_giay_to_luc !== null && $file->nguoi_chot_giay_to_id !== null;
        $evidence = self::evidence($file, $docs, $items);
        $note = $file->ghiChuHoSo()->where('cho_hoc_sinh_xem', false)
            ->where('noi_dung', 'like', self::MARKER.'%')->orderByDesc('id')->first();
        $confirmed = $saved && $eligible && $note && $note->nguoi_tao_id === $file->nguoi_chot_giay_to_id
            && hash_equals(self::MARKER.$evidence, $note->noi_dung);
        $state = $confirmed ? ($allWaived ? 'TOAN_BO_MIEN' : 'HOAN_TAT')
            : ($note ? 'CAN_RA_SOAT_LAI' : ($saved ? 'XAC_NHAN_CU' : 'CHUA_HOAN_TAT'));
        $canConfirm = $internal && $file->trang_thai === 'DANG_XU_LY' && $eligible && ! $confirmed;
        $result = ['da_xac_nhan' => (bool) $confirmed, 'trang_thai_ra_soat' => $state,
            'xac_nhan_luc' => $confirmed ? $file->chot_giay_to_luc->toISOString() : null,
            'tong_so' => $docs->count(), 'so_ap_dung' => $docs->count() - $counts['MIEN'],
            'so_mien' => $counts['MIEN'], 'so_dat' => $counts['DAT'], 'so_chua_dat' => $missing,
            'thong_ke' => $counts, 'toan_bo_mien' => $allWaived,
            'can_xac_nhan' => $canConfirm, 'du_lieu_hop_le' => $valid];
        if ($internal) {
            $snapshot = [$file->getAttributes(), $docs->map(fn ($doc) => [$doc->getAttributes(),
                $doc->phienBanHienTai?->getAttributes(), $doc->loaiGiayTo?->only(['id', 'ten_loai'])])->all(), $items->all(), $note?->id];
            $result += ['nguoi_xac_nhan_id' => $confirmed ? $file->nguoi_chot_giay_to_id : null,
                'ma_ra_soat' => $canConfirm ? self::hash($snapshot) : null, 'items' => $items->all()];
        }

        return $result;
    }

    public static function classify($doc): array
    {
        $version = $doc->phienBanHienTai;
        $group = 'CAN_KIEM_TRA';
        $reason = 'Trạng thái, phiên bản hoặc file không nhất quán; cần người phụ trách kiểm tra.';
        $known = $doc->loaiGiayTo !== null && $doc->duong_dan_file === null;
        $ownership = $version && $version->giay_to_ho_so_id === $doc->id && $version->yeu_cau_giay_to_truong_id === null;
        if ($doc->yeu_cau_nop === false) {
            $group = 'MIEN';
            $reason = 'Đã xác nhận không yêu cầu giấy tờ; dữ liệu cũ được giữ nguyên.';
        } elseif (array_key_exists('yeu_cau_nop', $doc->getAttributes()) && $doc->yeu_cau_nop === null && $doc->trang_thai !== 'NOT_REQUIRED') {
            $reason = 'Chưa xác nhận có yêu cầu giấy tờ này.';
        } elseif ($known && $doc->trang_thai === 'NOT_REQUIRED' && trim($doc->ly_do_khong_yeu_cau ?? '') !== '') {
            $group = 'MIEN';
            $reason = $doc->ly_do_khong_yeu_cau;
        } elseif ($known && $doc->trang_thai === 'NOT_SUBMITTED' && $doc->phien_ban_hien_tai_id === null) {
            $group = 'CHUA_NOP';
            $reason = 'Chưa nộp file giấy tờ.';
        } elseif ($known && $doc->trang_thai === 'NEEDS_SUPPLEMENT' && trim($doc->noi_dung_yeu_cau_bo_sung ?? '') !== ''
            && ($doc->phien_ban_hien_tai_id === null || $ownership)) {
            $group = 'CAN_BO_SUNG';
            $reason = $doc->noi_dung_yeu_cau_bo_sung;
        } elseif ($known && $ownership && RaSoatNopTruong::validFile($version, 'giay-to/'.$doc->id)) {
            if (in_array($doc->trang_thai, ['SUBMITTED', 'PROCESSING'], true) && $version->trang_thai_duyet === 'CHO_DUYET'
                && ! $doc->noi_dung_yeu_cau_bo_sung) {
                $group = 'CHO_KIEM_TRA';
                $reason = 'Đã nộp file, cần nhân viên kiểm tra và duyệt.';
            } elseif ($doc->trang_thai === 'COMPLETED' && $version->trang_thai_duyet === 'CHAP_NHAN'
                && $version->nguoi_duyet_id !== null && $version->duyet_luc !== null && ! $doc->noi_dung_yeu_cau_bo_sung) {
                $group = 'DAT';
                $reason = 'Phiên bản hiện tại đã được kiểm tra đạt.';
            }
        }

        return ['id' => $doc->id, 'ten_loai' => $doc->loaiGiayTo?->ten_loai ?? 'Giấy tờ chưa rõ loại',
            'trang_thai' => $doc->trang_thai, 'nhom' => $group, 'ly_do' => $reason];
    }

    private static function hash(array $data): string
    {
        return hash_hmac('sha256', json_encode($data, JSON_THROW_ON_ERROR), config('app.key'));
    }

    private static function evidence(HoSoDuHoc $file, Collection $docs, Collection $items): string
    {
        // A signed receipt in existing internal notes distinguishes old scope confirmations.
        // Paper receipt and internal comments do not change digital-document completeness.
        return self::hash([$file->id, $file->nguoi_chot_giay_to_id, $file->chot_giay_to_luc?->format('Y-m-d H:i:s'),
            $docs->map(fn ($doc) => [$doc->only(['id', 'loai_giay_to_id', 'trang_thai', 'phien_ban_hien_tai_id',
                'noi_dung_yeu_cau_bo_sung', 'ly_do_khong_yeu_cau', ...(array_key_exists('yeu_cau_nop', $doc->getAttributes()) ? ['yeu_cau_nop'] : [])]), $doc->phienBanHienTai?->getAttributes()])->all(), $items->all()]);
    }

    public static function confirm(NguoiDung $user, string $hoSo, string $token): void
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        DB::transaction(function () use ($user, $hoSo, $token) {
            $file = QuyenGiayTo::lockFile($user, $hoSo);
            $docs = $file->giayToHoSo()->with('loaiGiayTo')->orderBy('id')->lockForUpdate()->get();
            foreach ($docs as $doc) {
                $doc->setRelation('phienBanHienTai', $doc->phien_ban_hien_tai_id
                    ? $doc->phienBanHienTai()->lockForUpdate()->first() : null);
                $doc->setAttribute('lich_su_max_id', $doc->lichSu()->orderByDesc('id')->lockForUpdate()->first()?->id);
            }
            $review = self::review($file, $docs, $user);
            if (! $review['can_xac_nhan'] || ! hash_equals($review['ma_ra_soat'], $token)) {
                QuyenDangKyTruong::loi('Giấy tờ chưa đạt, đã thay đổi hoặc đã được xác nhận. Hãy tải lại và rà soát trước khi xác nhận.');
            }
            $file->chot_giay_to_luc = now();
            $file->nguoi_chot_giay_to_id = $user->id;
            $file->save();
            $file->ghiChuHoSo()->create(['nguoi_tao_id' => $user->id, 'cho_hoc_sinh_xem' => false,
                'noi_dung' => self::MARKER.self::evidence($file, $docs, collect($review['items']))]);
            $file->ghiChuHoSo()->create(['nguoi_tao_id' => $user->id, 'cho_hoc_sinh_xem' => false,
                'noi_dung' => $review['toan_bo_mien'] ? 'Hoàn tất rà soát: toàn bộ '.$review['so_mien'].' giấy tờ được miễn hợp lệ.'
                    : 'Hoàn tất rà soát: '.$review['so_dat'].' giấy tờ bắt buộc đã đạt, '.$review['so_mien'].' giấy tờ được miễn.']);
        }, 3);
    }
}
