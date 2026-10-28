<?php

namespace Tests\Feature;

use App\Models\ChuongTrinhTruong;
use App\Support\LichTuyenSinh;
use Carbon\CarbonImmutable;
use Tests\TestCase;

class LichTuyenSinhTest extends TestCase
{
    public function test_calendar_boundaries_missing_dates_and_configurable_warning(): void
    {
        // UTC 17:30 is already the following calendar day in Vietnam.
        $this->travelTo(CarbonImmutable::parse('2026-10-23T17:30:00Z'));
        foreach ([
            [null, null, 'CHUA_CAP_NHAT'],
            ['2026-10-01', null, 'CHUA_CAP_NHAT'],
            [null, '2026-11-01', 'CHUA_CAP_NHAT'],
            ['2026-11-01', '2026-10-01', 'CHUA_CAP_NHAT'],
            ['2026-10-25', '2026-11-10', 'CHUA_MO'],
            ['2026-10-24', '2026-11-10', 'DANG_NHAN'],
            ['2026-10-01', '2026-11-01', 'DANG_NHAN'],
            ['2026-10-01', '2026-10-31', 'SAP_HET_HAN'],
            ['2026-10-24', '2026-10-24', 'SAP_HET_HAN'],
            ['2026-10-01', '2026-10-23', 'HET_HAN'],
        ] as [$start, $end, $status]) {
            $program = new ChuongTrinhTruong(['ngay_mo_don'=>$start, 'han_nop_ho_so'=>$end]);
            $schedule = LichTuyenSinh::describe($program);
            $this->assertSame(['tu_ngay'=>$start, 'den_ngay'=>$end, 'trang_thai'=>$status,
                'dang_nhan'=>in_array($status, ['DANG_NHAN','SAP_HET_HAN'], true)], $schedule);
        }
        config(['tuyen_sinh.so_ngay_sap_het_han'=>3]);
        $this->assertSame('DANG_NHAN', LichTuyenSinh::describe(new ChuongTrinhTruong([
            'ngay_mo_don'=>'2026-10-01', 'han_nop_ho_so'=>'2026-10-28',
        ]))['trang_thai']);
    }
}
