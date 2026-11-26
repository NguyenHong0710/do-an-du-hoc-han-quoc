<?php

namespace App\Support;

use Illuminate\Support\Collection;

class TinhTienDoHoSo
{
    private const NAMES = ['Tiếp nhận hồ sơ', 'Tư vấn & chọn trường', 'Chuẩn bị & xử lý giấy tờ',
        'Nộp hồ sơ cho trường', 'Phỏng vấn trường', 'Nhận Invoice', 'Đóng học phí', 'Nhận Code / Thư mời',
        'Nộp hồ sơ xin Visa', 'Chờ kết quả Visa', 'Nhận Visa', 'Chuẩn bị xuất cảnh', 'Xuất cảnh',
        'Chuẩn bị giấy tờ', 'Dịch thuật hồ sơ', 'Xin tem tím', 'Xin tem vàng', 'Hoàn thiện hồ sơ'];

    // Read model only: never persist derived statuses, dates or percentages.
    public static function calculate(Collection $catalog, Collection $rows, Collection $documents, bool $confirmed, bool $internal, ?array $review = null, ?array $workflow = null, ?string $schoolState = null, ?\Carbon\CarbonImmutable $receptionCompletedAt = null, ?array $journey = null): array
    {
        $stages = $catalog->keyBy('ma_giai_doan');
        $progress = $rows->keyBy('giai_doan_ho_so_id');
        $codes = [...KhoiTaoHoSoDuHoc::CHINH, ...KhoiTaoHoSoDuHoc::CON];
        $warnings = [];
        $doc = self::documents($documents, $confirmed, $review);
        if ($workflow) {
            $selected = collect($workflow['items'])->where('yeu_cau_nop', true);
            $done = $selected->where('scan_da_duyet', true)->count();
            $doc = [...$doc, 'tong_so' => $selected->count(), 'so_ap_dung' => $selected->count(),
                'so_hoan_thanh' => $done, 'so_mien' => 0, 'da_xac_nhan' => $workflow['hoan_thanh'],
                'phan_tram_tam_tinh' => $selected->count() ? $done / $selected->count() * 100 : null, 'canh_bao' => []];
        }
        foreach ($doc['canh_bao'] as $warning) {
            $warnings[] = $warning;
        }
        $parentId = $stages->get('CHUAN_BI_XU_LY_GIAY_TO')?->id;
        $nodes = [];
        foreach ($codes as $index => $code) {
            $stage = $stages->get($code);
            $row = $stage ? $progress->get($stage->id) : null;
            $child = $index >= 13;
            $order = $child ? $index - 12 : $index + 1;
            $method = $code === 'CHUAN_BI_XU_LY_GIAY_TO' ? 'TU_BUOC_CON' : ($code === 'CHUAN_BI_GIAY_TO' ? 'TU_GIAY_TO' : 'THU_CONG');
            $valid = $stage && $row && $stage->thu_tu === $order && $stage->cach_xac_dinh === $method
                && $stage->giai_doan_cha_id === ($child ? $parentId : null) && (! $child || $parentId !== null);
            $state = $method === 'THU_CONG' ? $row?->trang_thai : null;
            if ($valid && $method === 'THU_CONG' && !($workflow !== null && $code === 'HOAN_THIEN_HO_SO')) {
                $valid = in_array($state, ['NOT_STARTED', 'PROCESSING', 'COMPLETED', 'NEEDS_SUPPLEMENT', 'NOT_APPLICABLE'], true)
                    && ($state !== 'PROCESSING' || $row->ngay_bat_dau !== null)
                    && ($state !== 'NEEDS_SUPPLEMENT' || trim($row->noi_dung_cong_khai ?? $row->ghi_chu ?? '') !== '')
                    && ($state !== 'NOT_APPLICABLE' || trim($row->ly_do_khong_ap_dung ?? '') !== '')
                    && ($state === 'COMPLETED' ? ($row->ngay_bat_dau && $row->ngay_hoan_thanh && $row->ngay_bat_dau->lte($row->ngay_hoan_thanh)) : $row->ngay_hoan_thanh === null);
            } elseif ($valid && $method !== 'THU_CONG') {
                $valid = $row->trang_thai === null && $row->ngay_bat_dau === null && $row->ngay_hoan_thanh === null;
            }
            $nodeWarnings = [];
            if (! $valid) {
                $nodeWarnings[] = ['ma' => 'BUOC_KHONG_DAY_DU', 'giai_doan' => $code, 'noi_dung' => 'Bước bị thiếu hoặc dữ liệu/cấu trúc chưa hợp lệ. Cần rà soát, không tự bổ sung.'];
                $state = null;
            }
            $percent = $valid && $method === 'THU_CONG' && $state !== 'NOT_APPLICABLE' ? ($state === 'COMPLETED' ? 100.0 : 0.0) : null;
            if ($valid && $method === 'TU_GIAY_TO') {
                $state = $doc['trang_thai_hieu_luc'];
                $percent = $doc['phan_tram'];
                $nodeWarnings = $doc['canh_bao'];
            }
            $nodes[$code] = [
                'id' => $row?->id, 'ma_giai_doan' => $code, 'ten_giai_doan' => $stage?->ten_giai_doan ?? self::NAMES[$index],
                'thu_tu' => $order, 'cach_xac_dinh' => $method, 'du_lieu_hop_le' => (bool) $valid,
                'trang_thai_hieu_luc' => $state, 'phan_tram' => $percent,
                'phan_tram_tam_tinh' => $method === 'TU_GIAY_TO' ? $doc['phan_tram_tam_tinh'] : null,
                'ngay_bat_dau' => $valid && $method === 'THU_CONG' ? $row->ngay_bat_dau?->toISOString() : null,
                'ngay_hoan_thanh' => $valid && $method === 'THU_CONG' ? $row->ngay_hoan_thanh?->toISOString() : null,
                // Initialization timestamps are not updates to a stage's business progress.
                'cap_nhat_luc' => $method === 'THU_CONG' && $row?->nguoi_cap_nhat_id ? $row->updated_at?->toISOString() : null,
                'noi_dung_cong_khai' => $row?->noi_dung_cong_khai,
                'phien_ban' => $internal ? $row?->phien_ban : null,
                ...($internal ? ['ghi_chu' => $row?->ghi_chu, 'ly_do_khong_ap_dung' => $row?->ly_do_khong_ap_dung,
                    'nguoi_cap_nhat_id' => $row?->nguoi_cap_nhat_id] : []),
                'can_cap_nhat' => false, 'canh_bao' => $nodeWarnings, 'buoc_con' => [],
            ];
            array_push($warnings, ...$nodeWarnings);
        }
        // Shared read model: repeated payment events cannot duplicate progress history.
        if ($receptionCompletedAt && $nodes['TIEP_NHAN_HO_SO']['du_lieu_hop_le']) {
            $node = &$nodes['TIEP_NHAN_HO_SO'];
            $node['trang_thai_hieu_luc'] = 'COMPLETED';
            $node['phan_tram'] = 100.0;
            $node['cach_xac_dinh'] = 'TU_THANH_TOAN';
            $node['ngay_hoan_thanh'] = $receptionCompletedAt->toISOString();
            if (! $node['ngay_bat_dau'] || $node['ngay_bat_dau'] > $node['ngay_hoan_thanh']) {
                $node['ngay_bat_dau'] = $node['ngay_hoan_thanh'];
            }
            $node['cap_nhat_luc'] = $node['ngay_hoan_thanh'];
            unset($node);
        }
        if ($workflow !== null) {
            foreach (QuyTrinhBuoc03::ORDER as $index => $code) {
                $step = $workflow['buoc'][$code] ?? null;
                $node = &$nodes[$code];
                $node['thu_tu'] = $index + 1;
                $node['trang_thai_hieu_luc'] = $step['trang_thai'] ?? null;
                $node['phan_tram'] = ! $step || $step['trang_thai'] === null || $step['trang_thai'] === 'NOT_APPLICABLE' ? null : ($step['trang_thai'] === 'COMPLETED' ? 100.0 : 0.0);
                $node['phan_tram_tam_tinh'] = null;
                $node['quy_trinh_buoc03'] = true;
                $node['can_ra_soat_lai'] = $step['can_ra_soat_lai'] ?? false;
                if ($code === 'DICH_THUAT_HO_SO') $node['ten_giai_doan'] = 'Dịch thuật và công chứng';
                if (in_array($code, ['CHUAN_BI_GIAY_TO', 'DICH_THUAT_HO_SO'], true)) {
                    $node['cach_xac_dinh'] = 'TU_GIAY_TO';
                    $node['ngay_bat_dau'] = $node['ngay_hoan_thanh'] = null;
                }
                if ($code === 'HOAN_THIEN_HO_SO') {
                    $node['cach_xac_dinh'] = 'TU_GIAY_TO';
                    $node['ngay_bat_dau'] = null;
                    $node['ngay_hoan_thanh'] = $step['ngay_hoan_thanh'] ?? null;
                    $node['cap_nhat_luc'] = $node['ngay_hoan_thanh'];
                }
                $messages = $step['thieu'] ?? $workflow['thieu'];
                if ($step['can_ra_soat_lai'] ?? false) array_unshift($messages, 'Giấy tờ hoặc công đoạn trước đã thay đổi; phải rà soát và xác nhận lại. Mốc cũ được giữ trong lịch sử.');
                $node['canh_bao'] = $messages ? [['ma' => 'BUOC03_CAN_HOAN_TAT', 'noi_dung' => 'Còn '.count($messages).' điều kiện cần kiểm tra tại Bước 03.']] : [];
                if (! $step || ($step['can_ra_soat_lai'] ?? false)) $node['ngay_hoan_thanh'] = null;
                unset($node);
            }
        }
        $children = collect($workflow !== null ? QuyTrinhBuoc03::ORDER : KhoiTaoHoSoDuHoc::CON)->map(fn ($code) => $nodes[$code]);
        $parent = &$nodes['CHUAN_BI_XU_LY_GIAY_TO'];
        $parent['buoc_con'] = $children->all();
        if ($parent['du_lieu_hop_le'] && $children->every(fn ($node) => $node['du_lieu_hop_le'])) {
            $parent['trang_thai_hieu_luc'] = self::aggregateState($children);
            $parent['phan_tram'] = self::average($children);
        } else {
            $parent['du_lieu_hop_le'] = false;
            $parent['trang_thai_hieu_luc'] = null;
            $parent['canh_bao'][] = ['ma' => 'THIEU_BUOC_CON', 'noi_dung' => 'Chưa đủ dữ liệu hợp lệ của năm bước con để tổng hợp.'];
        }
        unset($parent);
        if ($schoolState !== null) {
            $nodes[Buoc02::CODE]['trang_thai_hieu_luc'] = $schoolState;
            $nodes[Buoc02::CODE]['phan_tram'] = $schoolState === 'COMPLETED' ? 100.0 : 0.0;
            $nodes[Buoc02::CODE]['ten_giai_doan'] = 'Lựa chọn trường đăng ký';
            $nodes[Buoc02::CODE]['quy_trinh_buoc02'] = true;
            if ($schoolState !== 'COMPLETED') $nodes[Buoc02::CODE]['ngay_hoan_thanh'] = null;
        }
        if ($journey !== null) {
            foreach ($journey as $code=>$fact) {
                if (!isset($nodes[$code]) || !$nodes[$code]['du_lieu_hop_le']) continue;
                $nodes[$code]['trang_thai_hieu_luc'] = $fact['trang_thai'];
                $nodes[$code]['phan_tram'] = $fact['trang_thai']==='COMPLETED' ? 100.0 : 0.0;
                $nodes[$code]['nhan_quy_trinh'] = $fact['nhan'];
                $nodes[$code]['ngay_hoan_thanh'] = $fact['ngay'];
                $nodes[$code]['cach_xac_dinh'] = 'TU_SU_KIEN_TRUONG';
                $nodes[$code]['quy_trinh_truong'] = true;
                $nodes[$code]['can_cap_nhat'] = false;
            }
        }
        $main = collect(KhoiTaoHoSoDuHoc::CHINH)->map(fn ($code) => $nodes[$code]);
        $structureValid = $catalog->count() === 18 && $rows->count() === 18 && $stages->count() === 18
            && $progress->count() === 18 && $main->every(fn ($node) => $node['du_lieu_hop_le']);
        if (! $structureValid) {
            $warnings[] = ['ma' => 'TIMELINE_KHONG_DAY_DU', 'noi_dung' => 'Timeline chưa khớp đủ bộ chuẩn 13 giai đoạn chính và 5 bước con. Chưa thể tính tỷ lệ tổng.'];
        }
        $applicable = $main->where('trang_thai_hieu_luc', '!=', 'NOT_APPLICABLE');
        if ($applicable->isEmpty()) {
            $warnings[] = ['ma' => 'KHONG_CO_GIAI_DOAN_AP_DUNG', 'noi_dung' => 'Tất cả giai đoạn không áp dụng; không quy đổi thành 100%.'];
        }

        return ['items' => $main->all(), 'tong_hop' => [
            'so_giai_doan_chinh' => 13, 'so_ban_ghi_da_khoi_tao' => $rows->count(),
            'so_giai_doan_hoan_thanh' => $main->where('trang_thai_hieu_luc', 'COMPLETED')->count(),
            'so_giai_doan_khong_ap_dung' => $main->where('trang_thai_hieu_luc', 'NOT_APPLICABLE')->count(),
            'so_giai_doan_ap_dung' => $structureValid ? $applicable->count() : null,
            'du_cau_truc' => $structureValid, 'phan_tram' => $structureValid ? self::average($main) : null,
        ], 'giay_to' => $doc, 'canh_bao' => collect($warnings)->unique(fn ($w) => $w['ma'].($w['giai_doan'] ?? ''))->values()->all()];
    }

    private static function documents(Collection $documents, bool $confirmed, ?array $review): array
    {
        $total = $documents->count();
        $applied = $documents->where('trang_thai', '!=', 'NOT_REQUIRED');
        $n = $review['so_ap_dung'] ?? $applied->count();
        $m = $review['so_dat'] ?? $applied->where('trang_thai', 'COMPLETED')->count();
        $valid = $review ? ($review['thong_ke']['CAN_KIEM_TRA'] === 0 && ($total === 0 || $review['du_lieu_hop_le']))
            : $documents->every(fn ($d) => in_array($d->trang_thai, ['NOT_SUBMITTED', 'SUBMITTED', 'PROCESSING', 'COMPLETED', 'NEEDS_SUPPLEMENT', 'NOT_REQUIRED'], true));
        $state = match (true) {
            ! $valid => null,
            $total === 0 => 'NOT_STARTED',
            $n === 0 => 'NOT_APPLICABLE',
            $m === $n && $confirmed => 'COMPLETED',
            $applied->contains('trang_thai', 'NEEDS_SUPPLEMENT') => 'NEEDS_SUPPLEMENT',
            $applied->every(fn ($d) => $d->trang_thai === 'NOT_SUBMITTED') => 'NOT_STARTED',
            default => 'PROCESSING',
        };
        $warnings = [];
        if (! $valid || $total === 0) {
            $warnings[] = ['ma' => 'GIAY_TO_KHONG_DAY_DU', 'noi_dung' => 'Danh sách giấy tờ chưa được khởi tạo hoặc có dữ liệu chưa hợp lệ.'];
        } elseif ($n > 0 && ! $confirmed) {
            $warnings[] = ['ma' => 'GIAY_TO_CHUA_XAC_NHAN', 'noi_dung' => 'Chưa hoàn tất rà soát giấy tờ hoặc cần rà soát lại. Tỷ lệ giấy tờ chỉ tạm tính; chưa tính tỷ lệ giai đoạn cha và toàn hồ sơ.'];
        }

        return ['tong_so' => $total, 'so_ap_dung' => $n, 'so_hoan_thanh' => $m, 'so_mien' => $total - $n,
            'da_xac_nhan' => $confirmed, 'trang_thai_hieu_luc' => $state,
            'phan_tram' => $valid && $n > 0 && $confirmed ? $m / $n * 100 : null,
            'phan_tram_tam_tinh' => $valid && $n > 0 ? $m / $n * 100 : null, 'canh_bao' => $warnings];
    }

    private static function aggregateState(Collection $nodes): ?string
    {
        if ($nodes->contains(fn ($node) => $node['trang_thai_hieu_luc'] === null)) {
            return null;
        }
        $applied = $nodes->where('trang_thai_hieu_luc', '!=', 'NOT_APPLICABLE');

        return match (true) {
            $applied->isEmpty() => 'NOT_APPLICABLE',
            $applied->every(fn ($n) => $n['trang_thai_hieu_luc'] === 'COMPLETED') => 'COMPLETED',
            $applied->contains('trang_thai_hieu_luc', 'NEEDS_SUPPLEMENT') => 'NEEDS_SUPPLEMENT',
            $applied->every(fn ($n) => $n['trang_thai_hieu_luc'] === 'NOT_STARTED') => 'NOT_STARTED',
            default => 'PROCESSING',
        };
    }

    private static function average(Collection $nodes): ?float
    {
        $applied = $nodes->where('trang_thai_hieu_luc', '!=', 'NOT_APPLICABLE');
        if ($applied->isEmpty() || $applied->contains(fn ($n) => $n['phan_tram'] === null)) {
            return null;
        }

        return $applied->sum('phan_tram') / $applied->count();
    }
}
