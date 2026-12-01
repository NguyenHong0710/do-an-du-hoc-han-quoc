<?php

namespace App\Support;

use App\Models\GiaiDoanHoSo;
use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Models\TienDoHoSo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CapNhatTienDoHoSo
{
    public static function ready(): bool
    {
        return RequestSchema::remember(__METHOD__, fn () => RequestSchema::hasColumns('tien_do_ho_so', ['noi_dung_cong_khai', 'phien_ban']) && RequestSchema::hasTable('lich_su_tien_do_ho_so'));
    }

    public static function requireReady(): void
    {
        if (! self::ready()) {
            QuyenDangKyTruong::loi('Chức năng cập nhật và lịch sử tiến độ chưa sẵn sàng. Bạn vẫn có thể xem Timeline; vui lòng liên hệ quản trị viên.', 503);
        }
    }

    public static function update(NguoiDung $user, string $hoSo, string $tienDo, array $data): TienDoHoSo
    {
        abort_unless(in_array($user->role, ['ADMIN', 'STAFF'], true), 403);
        $snapshot = QuyenDangKyTruong::hoSo($user)->findOrFail($hoSo);
        $snapshot->tienDoHoSo()->findOrFail($tienDo);
        self::requireReady();

        return DB::transaction(function () use ($user, $snapshot, $tienDo, $data) {
            // Match creation's catalog -> student -> dossier order; guard structure under lock.
            $catalog = GiaiDoanHoSo::orderBy('id')->sharedLock()->get();
            HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();
            $file = HoSoDuHoc::whereKey($snapshot->id)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($user, $file);
            $row = $file->tienDoHoSo()->whereKey($tienDo)->lockForUpdate()->firstOrFail();
            $stage = $catalog->firstWhere('id', $row->giai_doan_ho_so_id);
            if (QuyTrinhTruong::ready() && in_array($stage?->ma_giai_doan, QuyTrinhTruong::CODES, true)) {
                self::invalid('trang_thai', 'Cập nhật sự kiện tại công đoạn tương ứng; tiến độ được tính tự động.');
            }
            if ($stage?->ma_giai_doan === 'TIEP_NHAN_HO_SO' && ThanhToanHp::receptionCompletedAt($file)) {
                self::invalid('trang_thai', 'Bước 01 đã được tiếp nhận từ hợp đồng và thanh toán đợt 1 đã xác nhận. Hãy tải lại tiến độ.');
            }
            if ($stage?->ma_giai_doan === Buoc02::CODE && Buoc02::ready()) {
                self::invalid('trang_thai', 'Bước 02 được tính từ phê duyệt lựa chọn; không cập nhật thủ công.');
            }
            if ($stage?->ma_giai_doan === 'HOAN_THIEN_HO_SO') {
                self::invalid('trang_thai', 'Hoàn thiện hồ sơ được xác định tự động từ giấy tờ và kết quả tem; không cập nhật thủ công.');
            }
            if ($stage?->ma_giai_doan === 'DICH_THUAT_HO_SO' && QuyTrinhBuoc03::ready()) {
                self::invalid('trang_thai', 'Dịch thuật và công chứng được tổng hợp từ từng giấy tờ; hãy cập nhật tại mục Giấy tờ.');
            }
            if (! $stage || $stage->cach_xac_dinh !== 'THU_CONG'
                || in_array($stage->ma_giai_doan, ['CHUAN_BI_XU_LY_GIAY_TO', 'CHUAN_BI_GIAY_TO'], true)) {
                self::invalid('trang_thai', 'Không được cập nhật trực tiếp bước tính từ giấy tờ hoặc bước con.');
            }
            $tree = TinhTienDoHoSo::calculate($catalog, $file->tienDoHoSo()->get(), collect(), false, true);
            if (! $tree['tong_hop']['du_cau_truc']) {
                QuyenDangKyTruong::loi('Dữ liệu hoặc cấu trúc Timeline chưa hợp lệ. Cần rà soát trước khi cập nhật.');
            }
            $latest = $row->lichSu()->orderByDesc('phien_ban')->lockForUpdate()->first();
            if (($latest?->phien_ban ?? 0) !== $row->phien_ban) {
                QuyenDangKyTruong::loi('Phiên bản và lịch sử tiến độ không khớp. Cần rà soát dữ liệu.');
            }
            if ((int) $data['phien_ban'] !== $row->phien_ban) {
                QuyenDangKyTruong::loi('Tiến độ đã được thay đổi. Hãy tải lại; không ghi đè phiên bản cũ.');
            }
            $next = self::values($data, $stage->ma_giai_doan);
            if ($stage->ma_giai_doan === 'NOP_HO_SO_TRUONG'
                && ($next['trang_thai'] !== 'NOT_STARTED' || $next['ngay_bat_dau'] !== null)) {
                app(DieuKienNopSauBuoc03::class)->check($file, $data['ngay_bat_dau']);
                Buoc02::requireReady();
                if (!$file->dangKyTruong()->whereNotNull('ngay_nop')->exists()) self::invalid('trang_thai','Ghi nhận lần nộp thực tế cho trường đủ điều kiện tại Bước 04 trước khi cập nhật tiến độ.');
            }
            if (QuyTrinhBuoc03::ready()) {
                $next['bang_chung_buoc03'] = in_array($stage->ma_giai_doan, QuyTrinhBuoc03::MANUAL, true)
                    ? QuyTrinhBuoc03::evidenceFor($file, $stage->ma_giai_doan, $next['trang_thai']) : $row->bang_chung_buoc03;
                if ($stage->ma_giai_doan === 'XIN_TEM_TIM' && $next['ngay_bat_dau']) {
                    $yellow = $file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', 'XIN_TEM_VANG'))->first();
                    if ($yellow?->ngay_hoan_thanh && $next['ngay_bat_dau']->lt($yellow->ngay_hoan_thanh)) self::invalid('ngay_bat_dau', 'Tem tím không được bắt đầu trước ngày hoàn thành tem vàng.');
                }
                if ($stage->ma_giai_doan === 'HOAN_THIEN_HO_SO' && $next['ngay_hoan_thanh']) {
                    $purple = $file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', 'XIN_TEM_TIM'))->first();
                    if ($purple?->ngay_hoan_thanh && $next['ngay_hoan_thanh']->lt($purple->ngay_hoan_thanh)) self::invalid('ngay_hoan_thanh', 'Ngày hoàn thiện không được trước ngày hoàn thành tem tím.');
                }
            } elseif (in_array($stage->ma_giai_doan, QuyTrinhBuoc03::MANUAL, true)) {
                QuyTrinhBuoc03::requireReady();
            }
            $before = self::snapshot($row);
            $after = [...$next];
            foreach (['ngay_bat_dau', 'ngay_hoan_thanh'] as $field) {
                $after[$field] = $next[$field]?->format('Y-m-d H:i:s');
            }
            if ($before === $after) {
                QuyenDangKyTruong::loi('Thông tin không thay đổi. Không tạo lịch sử trùng.');
            }
            $reason = self::text($data['ly_do_thay_doi'] ?? null);
            $correction = ($before['trang_thai'] === 'COMPLETED' && $after['trang_thai'] !== 'COMPLETED')
                || ($before['trang_thai'] !== 'NOT_STARTED' && $after['trang_thai'] === 'NOT_STARTED')
                || ($before['trang_thai'] === 'NOT_APPLICABLE' && $after['trang_thai'] !== 'NOT_APPLICABLE');
            foreach (['ngay_bat_dau', 'ngay_hoan_thanh'] as $field) {
                $correction = $correction || ($before[$field] !== null && $before[$field] !== $after[$field]);
            }
            if ($correction && $reason === null) {
                self::invalid('ly_do_thay_doi', 'Cần lý do khi mở lại, đính chính ngày đã ghi hoặc khôi phục bước không áp dụng.');
            }
            $row->fill($next);
            if (array_key_exists('bang_chung_buoc03', $next)) $row->bang_chung_buoc03 = $next['bang_chung_buoc03'];
            $row->nguoi_cap_nhat_id = $user->id;
            $row->phien_ban++;
            $row->save();
            $history = ['ho_so_du_hoc_id' => $file->id, 'phien_ban' => $row->phien_ban,
                'nguoi_cap_nhat_id' => $user->id, 'ly_do_thay_doi' => $reason];
            foreach (['truoc' => $before, 'sau' => $after] as $side => $values) {
                foreach ($values as $key => $value) {
                    $history[$key.'_'.$side] = $value;
                }
            }
            $row->lichSu()->create($history);
            if (in_array($stage->ma_giai_doan, ['NHAN_INVOICE', 'NHAN_VISA'], true)) {
                ThanhToanHp::notifyEligible($file);
            }

            return $row;
        }, 3);
    }

    private static function values(array $data, string $code): array
    {
        $start = $data['ngay_bat_dau'] === null ? null : CarbonImmutable::parse($data['ngay_bat_dau'])->utc();
        $end = $data['ngay_hoan_thanh'] === null ? null : CarbonImmutable::parse($data['ngay_hoan_thanh'])->utc();
        $state = $data['trang_thai'];
        if (in_array($state, ['PROCESSING', 'COMPLETED'], true) && ! $start) {
            self::invalid('ngay_bat_dau', 'Cần ngày bắt đầu thực tế. Hệ thống không tự lấy ngày hiện tại.');
        }
        if ($start?->isFuture()) {
            self::invalid('ngay_bat_dau', 'Ngày bắt đầu thực tế không được ở tương lai.');
        }
        if ($state === 'COMPLETED' && (! $end || $end->isFuture() || $start->gt($end))) {
            self::invalid('ngay_hoan_thanh', 'Ngày hoàn thành thực tế phải từ ngày bắt đầu đến thời điểm hiện tại.');
        }
        if ($state !== 'COMPLETED' && $end !== null) {
            self::invalid('ngay_hoan_thanh', 'Bước chưa hoàn thành phải để ngày hoàn thành trống; mốc cũ được giữ trong lịch sử.');
        }
        $public = self::text($data['noi_dung_cong_khai']);
        $exemption = self::text($data['ly_do_khong_ap_dung']);
        if ($state === 'NEEDS_SUPPLEMENT' && $public === null) {
            self::invalid('noi_dung_cong_khai', 'Cần nhập nội dung bổ sung để học sinh biết việc cần làm.');
        }
        if ($state === 'NOT_APPLICABLE' && ($exemption === null || in_array($code, ['NHAN_VISA', 'XUAT_CANH'], true))) {
            self::invalid('ly_do_khong_ap_dung', $exemption === null ? 'Cần lý do không áp dụng.' : 'Không được miễn bước Nhận Visa hoặc Xuất cảnh để hoàn tất hồ sơ.');
        }
        if ($state !== 'NOT_APPLICABLE' && $exemption !== null) {
            self::invalid('ly_do_khong_ap_dung', 'Chỉ nhập lý do không áp dụng khi chọn trạng thái Không áp dụng.');
        }

        return ['trang_thai' => $state, 'ngay_bat_dau' => $start, 'ngay_hoan_thanh' => $end,
            'ghi_chu' => self::text($data['ghi_chu']), 'noi_dung_cong_khai' => $public, 'ly_do_khong_ap_dung' => $exemption];
    }

    public static function snapshot(TienDoHoSo $row): array
    {
        return ['trang_thai' => $row->trang_thai, 'ngay_bat_dau' => $row->ngay_bat_dau?->format('Y-m-d H:i:s'),
            'ngay_hoan_thanh' => $row->ngay_hoan_thanh?->format('Y-m-d H:i:s'), 'ghi_chu' => $row->ghi_chu,
            'noi_dung_cong_khai' => $row->noi_dung_cong_khai, 'ly_do_khong_ap_dung' => $row->ly_do_khong_ap_dung,
            ...(QuyTrinhBuoc03::ready() ? ['bang_chung_buoc03' => $row->bang_chung_buoc03] : [])];
    }

    private static function text(?string $value): ?string
    {
        $value = trim($value ?? '');

        return $value === '' ? null : $value;
    }

    private static function invalid(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
