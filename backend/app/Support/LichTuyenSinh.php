<?php

namespace App\Support;

use App\Models\ChuongTrinhTruong;
use Carbon\CarbonImmutable;

class LichTuyenSinh
{
    public static function describe(ChuongTrinhTruong $program): array
    {
        $start = $program->ngay_mo_don?->format('Y-m-d');
        $end = $program->han_nop_ho_so?->format('Y-m-d');
        $today = CarbonImmutable::now(config('tuyen_sinh.mui_gio'))->startOfDay();
        $status = 'CHUA_CAP_NHAT';
        if ($start && $end && $start <= $end) {
            $status = $today->toDateString() < $start ? 'CHUA_MO'
                : ($today->toDateString() > $end ? 'HET_HAN'
                : ($today->diffInDays(CarbonImmutable::parse($end, $today->timezone)) <= (int) config('tuyen_sinh.so_ngay_sap_het_han', 7) ? 'SAP_HET_HAN' : 'DANG_NHAN'));
        }
        return ['tu_ngay' => $start, 'den_ngay' => $end, 'trang_thai' => $status,
            'dang_nhan' => in_array($status, ['DANG_NHAN', 'SAP_HET_HAN'], true)];
    }

    public static function check(ChuongTrinhTruong $program, ?string $reason = null, bool $confirmed = false): void
    {
        $schedule = self::describe($program);
        // Calendar dates are advisory. Only an explicitly out-of-window current
        // status requires acknowledgement; missing dates never invent a restriction.
        if (in_array($schedule['trang_thai'], ['CHUA_MO', 'HET_HAN'], true) && (! $confirmed || trim($reason ?? '') === '')) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'xac_nhan_ngoai_lich' => 'Chương trình hiện chưa mở hoặc đã hết hạn nhận hồ sơ. Cần xác nhận nộp ngoài lịch và nhập lý do. Nếu lịch vừa thay đổi, hãy tải lại để xác nhận.',
            ]);
        }
    }
}
