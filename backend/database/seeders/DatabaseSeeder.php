<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // All eight seeders succeed together, or their writes are rolled back.
        DB::transaction(function () {
            $this->call([
                NguoiDungSeeder::class,
                KhuVucSeeder::class,
                HeDuHocSeeder::class,
                NganhHocSeeder::class,
                TruongSeeder::class,
                ChuongTrinhTruongSeeder::class,
                LoaiGiayToSeeder::class,
                GiaiDoanHoSoSeeder::class,
            ]);
        });
    }
}
