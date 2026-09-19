<?php

namespace Database\Seeders;

use App\Models\KhuVuc;
use Illuminate\Database\Seeder;

class KhuVucSeeder extends Seeder
{
    private const DU_LIEU = [
        ['ma_khu_vuc' => 'DEMO_KV_A', 'ten_khu_vuc' => 'Thành phố A (DEMO)', 'trang_thai' => 'HOAT_DONG'],
        ['ma_khu_vuc' => 'DEMO_KV_B', 'ten_khu_vuc' => 'Thành phố B (DEMO)', 'trang_thai' => 'HOAT_DONG'],
    ];

    public function run(): void
    {
        foreach (self::DU_LIEU as $duLieu) {
            KhuVuc::query()->firstOrCreate(['ma_khu_vuc' => $duLieu['ma_khu_vuc']], $duLieu);
        }
    }
}
