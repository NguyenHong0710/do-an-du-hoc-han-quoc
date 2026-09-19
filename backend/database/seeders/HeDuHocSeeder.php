<?php

namespace Database\Seeders;

use App\Models\HeDuHoc;
use Illuminate\Database\Seeder;

class HeDuHocSeeder extends Seeder
{
    private const DU_LIEU = [
        [
            'ma_he' => 'D4-1',
            'ten_he' => 'Hệ tiếng',
            'mo_ta' => 'Hệ học tiếng Hàn trong phạm vi đồ án.',
            'trang_thai' => 'HOAT_DONG',
        ],
        [
            'ma_he' => 'D2',
            'ten_he' => 'Hệ chuyên ngành',
            'mo_ta' => 'Hệ học chuyên ngành trong phạm vi đồ án.',
            'trang_thai' => 'HOAT_DONG',
        ],
    ];

    public function run(): void
    {
        foreach (self::DU_LIEU as $duLieu) {
            HeDuHoc::query()->firstOrCreate(['ma_he' => $duLieu['ma_he']], $duLieu);
        }
    }
}
