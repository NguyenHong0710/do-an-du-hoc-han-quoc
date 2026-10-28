<?php

namespace App\Support;

use Illuminate\Support\Facades\Schema;

/** Shared intake projection; legacy rows remain available as evidence, never rewritten. */
class TiepNhanGiayTo
{
    public static function ready(): bool
    {
        return Schema::hasColumns('giay_to_ho_so', ['so_ban_can_nop', 'so_ban_da_nhan', 'huong_dan_nop', 'ban_giay_hop_le', 'yeu_cau_nop_luc', 'yeu_cau_nop_nguon']);
    }

    public static function requireReady(): void
    {
        if (!self::ready()) QuyenDangKyTruong::loi('Chức năng tiếp nhận đang chờ cập nhật cấu trúc dữ liệu. Dữ liệu cũ vẫn được giữ nguyên.', 503);
    }

    public static function rules($doc): array
    {
        $rule = config('buoc03.quy_dinh.'.$doc->loaiGiayTo->ma_loai, []);
        return ['can_dich_thuat' => $rule['dich_thuat'] ?? null, 'can_cong_chung' => $rule['cong_chung'] ?? null];
    }

    public static function paper($doc): array
    {
        $legacy = $doc->banGiay()->where('ap_dung', true)->orderBy('id')->sharedLock()->get();
        $one = $legacy->count() === 1 ? $legacy->first() : null;
        $required = $doc->so_ban_can_nop ?? $one?->so_can_nop;
        $received = $doc->so_ban_da_nhan ?? $one?->so_da_nhan;
        $valid = $doc->ban_giay_hop_le;
        return ['so_ban_can_nop' => $required, 'so_ban_da_nhan' => $received,
            'huong_dan_nop' => $doc->huong_dan_nop ?? ($one?->loai_ban ?? ''), 'ban_giay_hop_le' => $valid,
            'du_ban' => $required !== null && ($required === 0 || ($received !== null && $received >= $required)),
            'can_ra_soat_ban_cu' => $doc->so_ban_da_nhan === null && $legacy->count() > 1,
            'ban_cu' => $legacy->map(fn ($r) => $r->only(['loai_ban', 'so_can_nop', 'so_da_nhan']))->all()];
    }

    public static function requestSource($doc): string
    {
        $paper = self::paper($doc);
        return hash('sha256', json_encode([$doc->id, $paper['so_ban_can_nop'], $paper['huong_dan_nop']], JSON_THROW_ON_ERROR));
    }

    public static function requested($doc): bool
    {
        return $doc->yeu_cau_nop === true && $doc->yeu_cau_nop_luc !== null;
    }

    public static function paperRequested($doc): bool
    {
        $event = $doc->lichSu()->where('su_kien', 'YEU_CAU_BAN_GIAY')->latest('id')->sharedLock()->first();
        if ($event) {
            $paper = self::paper($doc);
            $request = $event->chi_tiet_sau['yeu_cau'] ?? [];
            return ($request['so_ban_can_nop'] ?? null) === $paper['so_ban_can_nop']
                && ($request['huong_dan_nop'] ?? '') === $paper['huong_dan_nop'];
        }
        // A previously sent combined request remains valid; never make the student resubmit.
        return self::requested($doc) && hash_equals(self::requestSource($doc), $doc->yeu_cau_nop_nguon ?? '');
    }

    public static function stampGroup($doc): ?string
    {
        foreach (config('buoc03.bo_tem') as $group => $pair) if (in_array($doc->loaiGiayTo->ma_loai, array_merge(...$pair), true)) return $group;
        return null;
    }

    public static function view($doc): array
    {
        $paper = self::paper($doc);$requested = self::requested($doc);
        $scan = XacNhanDanhSachGiayTo::classify($doc)['nhom'] === 'DAT';
        $paperRequested = self::paperRequested($doc);
        $complete = $scan && $paper['du_ban'] && ($paper['so_ban_can_nop'] === 0 || $paper['ban_giay_hop_le'] === true);
        $state = $doc->yeu_cau_nop !== true ? 'NGOAI_DANH_SACH' : ($complete ? 'DA_NHAN_DU'
            : (($doc->phien_ban_hien_tai_id || ($paper['so_ban_da_nhan'] ?? 0) > 0) ? 'DANG_TIEP_NHAN' : ($requested ? 'DA_YEU_CAU_NOP' : 'TRONG_DANH_SACH')));
        $action = $doc->yeu_cau_nop !== true ? null : ($scan ? ($complete ? 'XU_LY' : ($paperRequested ? 'NHAN_BAN' : 'YEU_CAU_BAN_GIAY'))
            : (in_array($doc->trang_thai, ['SUBMITTED', 'PROCESSING'], true) ? 'DUYET'
                : ($requested || $doc->trang_thai === 'NEEDS_SUPPLEMENT' ? 'CHO_FILE' : 'YEU_CAU_FILE')));
        return [...$paper, ...self::rules($doc), 'da_yeu_cau_nop' => $requested, 'da_yeu_cau_ban_giay' => $paperRequested,
            'hanh_dong_chinh' => $action, 'yeu_cau_nop_luc' => $doc->yeu_cau_nop_luc,
            'trang_thai_tiep_nhan' => $state, 'nhom_tem' => self::stampGroup($doc), 'scan_da_duyet' => $scan];
    }

    public static function history($doc, $user, string $action, array $before, array $after, string $message, ?string $note = null)
    {
        return $doc->lichSu()->create(['su_kien' => $action, 'phien_ban_giay_to_id' => $doc->phien_ban_hien_tai_id,
            'trang_thai_truoc' => $doc->trang_thai, 'trang_thai_sau' => $doc->trang_thai,
            'ban_giay_truoc' => $doc->trang_thai_ban_giay, 'ban_giay_sau' => $doc->trang_thai_ban_giay,
            'ngay_nhan_truoc' => $doc->ngay_nhan_ban_giay, 'ngay_nhan_sau' => $doc->ngay_nhan_ban_giay,
            'chi_tiet_truoc' => ['yeu_cau' => $before], 'chi_tiet_sau' => ['yeu_cau' => $after],
            'noi_dung_cong_khai' => $message, 'ghi_chu_noi_bo' => $note, 'nguoi_thuc_hien_id' => $user->id]);
    }
}
