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
        // The former single-document form confirmed a total and validity without
        // updating copy rows. Honour that recorded receipt, not stale copy counts.
        // Typed batch receipts keep enforcing every per-type requirement.
        $receipt = $doc->lichSu()->where('su_kien', 'NHAN_BAN')->latest('id')->sharedLock()->first();
        $after = $receipt?->chi_tiet_sau['yeu_cau'] ?? [];
        $before = $receipt?->chi_tiet_truoc['yeu_cau'] ?? [];
        $confirmedTotal = $valid === true && $doc->so_ban_da_nhan !== null
            && ($legacy->isEmpty() || $legacy->sum('so_da_nhan') !== $received)
            && ($after['so_ban_da_nhan'] ?? null) === $received && ($after['ban_giay_hop_le'] ?? null) === true
            && !($after['tiep_nhan_theo_lo'] ?? false)
            && (!array_key_exists('ban_giay', $after) || ($before['ban_giay'] ?? []) === $after['ban_giay']);
        $enough = $required !== null && ($required === 0 || ($received !== null && $received >= $required))
            && ($confirmedTotal || $legacy->every(fn ($copy) => $copy->so_can_nop === null || ($copy->so_da_nhan ?? 0) >= $copy->so_can_nop));
        return ['so_ban_can_nop' => $required, 'so_ban_da_nhan' => $received,
            'huong_dan_nop' => $doc->huong_dan_nop ?? ($one?->loai_ban ?? ''), 'ban_giay_hop_le' => $valid,
            'du_ban' => $enough,
            'xac_nhan_theo_tong' => $confirmedTotal && $legacy->isNotEmpty(),
            'ban_giay' => $legacy->map(fn ($r) => $r->only(['loai_ban', 'so_can_nop', 'so_da_nhan']))->all(),
            'dung_loai_xu_ly' => $confirmedTotal || $legacy->isEmpty() || $legacy->contains(fn ($r) => ($r->so_da_nhan ?? 0) > 0 && in_array($r->loai_ban, ['BAN_GOC', 'BAN_SAO_CONG_CHUNG', 'Bản gốc', 'Bản sao công chứng', 'Bản sao chứng thực', 'Bản công chứng'], true)),
            'can_ra_soat_ban_cu' => !$confirmedTotal && $doc->so_ban_da_nhan === null && $legacy->count() > 1,
            'ban_cu' => $legacy->map(fn ($r) => $r->only(['loai_ban', 'so_can_nop', 'so_da_nhan']))->all()];
    }

    public static function requestSource($doc): string
    {
        $paper = self::paper($doc);
        return hash('sha256', json_encode([$doc->id, $paper['so_ban_can_nop'], $paper['huong_dan_nop']], JSON_THROW_ON_ERROR));
    }

    public static function requested($doc): bool
    {
        return $doc->yeu_cau_nop === true; // Saving the checklist is the scan submission request.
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

    public static function requestPaperAfterApproval($doc, $user, array $data = [])
    {
        if (!self::ready() || $doc->yeu_cau_nop !== true) return null;
        $paper = self::paper($doc);
        if (self::paperRequested($doc) || ($paper['du_ban'] && ($paper['so_ban_can_nop'] === 0 || $paper['ban_giay_hop_le'] === true))) return null;
        // Quantities already agreed with HP always win. Never invent a default count.
        if ($paper['so_ban_can_nop'] === null && isset($data['so_ban_can_nop'])) $doc->so_ban_can_nop = (int) $data['so_ban_can_nop'];
        if (!$paper['huong_dan_nop'] && !empty($data['huong_dan_nop'])) $doc->huong_dan_nop = trim($data['huong_dan_nop']);
        $doc->save();
        $after = self::paper($doc);
        $message = 'File scan hợp lệ. Vui lòng nộp bản giấy tại HP.'
            .($after['so_ban_can_nop'] === null ? ' HP sẽ xác nhận số lượng bản cần nộp.' : ' Số lượng yêu cầu: '.$after['so_ban_can_nop'].' bản.')
            .' '.$after['huong_dan_nop'].' Chỉ bổ sung phần còn thiếu; giữ nguyên phần HP đã tiếp nhận.';
        return self::history($doc, $user, 'YEU_CAU_BAN_GIAY', $paper, $after, $message);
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
        $paperState = $doc->yeu_cau_nop !== true || $paper['so_ban_can_nop'] === 0 ? 'KHONG_AP_DUNG'
            : ($complete ? 'DA_NHAN_DU' : (($paper['so_ban_da_nhan'] ?? 0) > 0
                ? ($paper['du_ban'] ? 'CHO_XAC_NHAN_HOP_LE' : 'MOT_PHAN') : 'CHUA_NOP'));
        return [...$paper, ...self::rules($doc), 'trang_thai_ban_giay_hieu_luc' => $paperState, 'da_yeu_cau_nop' => $requested, 'da_yeu_cau_ban_giay' => $paperRequested,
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
