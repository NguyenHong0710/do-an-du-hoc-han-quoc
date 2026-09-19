<?php

namespace Database\Seeders;

use App\Models\NguoiDung;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class NguoiDungSeeder extends Seeder
{
    // Demo credentials for local development, not a production account.
    private const EMAIL_DEMO = 'admin@duhoc.test';

    private const MAT_KHAU_DEMO = 'DuHocDemo@123';

    public function run(): void
    {
        $nguoiDung = NguoiDung::query()->firstOrNew(['email' => self::EMAIL_DEMO]);

        if ($nguoiDung->exists) {
            if ($nguoiDung->role !== 'ADMIN') {
                throw new RuntimeException('Email ADMIN demo đã thuộc tài khoản khác; không tự nâng quyền.');
            }

            // Reruns do not reset the password or reactivate a locked account.
            return;
        }

        $nguoiDung->password = Hash::make(self::MAT_KHAU_DEMO);
        // Assign explicitly because role/status are deliberately not fillable.
        $nguoiDung->role = 'ADMIN';
        $nguoiDung->trang_thai = 'HOAT_DONG';
        $nguoiDung->save();
    }
}
