<?php

namespace Database\Seeders;

use App\Models\KhuVuc;
use App\Models\Truong;
use Illuminate\Database\Seeder;

class TruongSeeder extends Seeder
{
    // Lookup codes are resolved to real IDs; they are not extra database columns.
    private const DU_LIEU = [
        [
            'ma_truong' => 'DEMO_TRUONG_A',
            'ten_truong' => 'Đại học A (DEMO)',
            'ma_khu_vuc' => 'DEMO_KV_A',
            'gioi_thieu' => 'DEMO: trường giả lập để kiểm tra lọc, so sánh và liên kết hồ sơ; không phải trường thực tế.',
            'dia_chi' => 'Thành phố A (DEMO)',
            'trang_thai' => 'NHAP',
        ],
        [
            'ma_truong' => 'DEMO_TRUONG_B',
            'ten_truong' => 'Đại học B (DEMO)',
            'ma_khu_vuc' => 'DEMO_KV_B',
            'gioi_thieu' => 'DEMO: trường giả lập để kiểm tra lọc, so sánh và liên kết hồ sơ; không phải trường thực tế.',
            'dia_chi' => 'Thành phố B (DEMO)',
            'trang_thai' => 'NHAP',
        ],
    ];

    public function run(): void
    {
        foreach (self::DU_LIEU as $duLieu) {
            $khuVuc = KhuVuc::query()->where('ma_khu_vuc', $duLieu['ma_khu_vuc'])->firstOrFail();
            unset($duLieu['ma_khu_vuc']);
            $duLieu['khu_vuc_id'] = $khuVuc->getKey();

            Truong::query()->firstOrCreate(['ma_truong' => $duLieu['ma_truong']], $duLieu);
        }
    }
}
