<?php

namespace Database\Seeders;

use App\Models\NganhHoc;
use Illuminate\Database\Seeder;

class NganhHocSeeder extends Seeder
{
    private const DU_LIEU = [
        [
            'ma_nganh' => 'CNTT',
            'ten_nganh' => 'Công nghệ thông tin',
            'mo_ta' => 'Danh mục ngành dùng cho bộ chương trình DEMO của đồ án.',
            'trang_thai' => 'HOAT_DONG',
        ],
        [
            'ma_nganh' => 'QTKD',
            'ten_nganh' => 'Quản trị kinh doanh',
            'mo_ta' => 'Danh mục ngành dùng cho bộ chương trình DEMO của đồ án.',
            'trang_thai' => 'HOAT_DONG',
        ],
    ];

    public function run(): void
    {
        foreach (self::DU_LIEU as $duLieu) {
            NganhHoc::query()->firstOrCreate(['ma_nganh' => $duLieu['ma_nganh']], $duLieu);
        }
    }
}
