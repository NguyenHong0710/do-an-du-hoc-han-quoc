<?php

namespace Tests\Support;

use App\Models\ChuongTrinhTruong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Models\Truong;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

abstract class DangKyTruongTestCase extends TestCase
{
    protected bool $submissionSchema = false;

    protected NguoiDung $admin;

    protected NguoiDung $staff;

    protected NguoiDung $student;

    protected HoSoDuHoc $file;

    protected HoSoDuHoc $otherFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->getPdo()->sqliteCreateFunction('CHAR_LENGTH', fn ($value) => $value === null ? null : mb_strlen($value), 1);
        foreach (['000001_create_nguoi_dung', '000002_create_khu_vuc', '000003_create_he_du_hoc',
            '000004_create_nganh_hoc', '000005_create_nhan_vien', '000007_create_truong'] as $name) {
            (require database_path('migrations/2026_09_18_'.$name.'_table.php'))->up();
        }
        HocSinhSqliteSchema::create();
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php', true);
        TruongSqliteSchema::createCheckedTable('ho_so_du_hoc', '2026_09_18_000009_create_ho_so_du_hoc_table.php');
        TruongSqliteSchema::createCheckedTable('dang_ky_truong', '2026_10_09_000001_create_dang_ky_truong_table.php');
        TruongSqliteSchema::createCheckedTable('lich_su_dang_ky_truong', '2026_10_09_000002_create_lich_su_dang_ky_truong_table.php', false, true, $this->submissionSchema);
        TruongSqliteSchema::createCheckedTable('lich_su_chon_truong', '2026_10_09_000004_create_lich_su_chon_truong_table.php');
        $this->admin = $this->account('ADMIN');
        $this->staff = $this->account('STAFF');
        $this->student = $this->account('STUDENT');
        $employee = $this->staff->nhanVien()->create(['ma_nhan_vien' => 'NV01', 'ho_ten' => 'Nhân viên 1']);
        $student = $this->student->hocSinh()->create(['ho_ten' => 'Học sinh 1']);
        $other = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Học sinh 2']);
        $this->file = HoSoDuHoc::create(['ma_ho_so' => 'HS20260001', 'hoc_sinh_id' => $student->id,
            'nhan_vien_id' => $employee->id, 'ngay_bat_dau' => '2026-10-09', 'trang_thai' => 'DANG_XU_LY', 'ghi_chu' => 'Bí mật hồ sơ']);
        $this->otherFile = HoSoDuHoc::create(['ma_ho_so' => 'HS20260002', 'hoc_sinh_id' => $other->id,
            'ngay_bat_dau' => '2026-10-09', 'trang_thai' => 'DANG_XU_LY']);
        DB::table('khu_vuc')->insert(['id' => 1, 'ma_khu_vuc' => 'SEOUL', 'ten_khu_vuc' => 'Seoul']);
        DB::table('he_du_hoc')->insert([
            ['id' => 1, 'ma_he' => 'D2-2', 'ten_he' => 'Đại học'],
            ['id' => 2, 'ma_he' => 'D2-1', 'ten_he' => 'Cao đẳng'],
        ]);
        DB::table('nganh_hoc')->insert(['id' => 1, 'ma_nganh' => 'CNTT', 'ten_nganh' => 'Công nghệ thông tin']);
        foreach ([1, 2] as $id) {
            Truong::create(['id' => $id, 'ma_truong' => 'T'.$id, 'ten_truong' => 'Trường '.$id, 'khu_vuc_id' => 1, 'trang_thai' => 'CONG_KHAI']);
            ChuongTrinhTruong::create(['ma_chuong_trinh' => 'CT'.$id, 'ten_chuong_trinh' => 'Chương trình '.$id,
                'truong_id' => $id, 'he_du_hoc_id' => 1, 'nam_tuyen_sinh' => 2027, 'thang_nhap_hoc' => 3, 'trang_thai' => 'CONG_KHAI']);
        }
    }

    protected function account(string $role): NguoiDung
    {
        $user = new NguoiDung;
        $user->forceFill(['email' => 'user'.(NguoiDung::count() + 1).'@dangky.test', 'password' => 'MatKhau@123',
            'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return $user;
    }

    protected function api(string $method, string $path, array $data = [], ?NguoiDung $user = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $token = $user ? app('tymon.jwt')->fromUser($user) : null;

        return $this->json($method, '/api'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    protected function path(?HoSoDuHoc $file = null): string
    {
        return '/ho-so-du-hoc/'.($file ?? $this->file)->id.'/dang-ky-truong';
    }

    protected function create(int $program = 1, ?NguoiDung $user = null, ?HoSoDuHoc $file = null): TestResponse
    {
        return $this->api('POST', $this->path($file), ['chuong_trinh_truong_id' => $program, 'ghi_chu' => 'Bí mật đăng ký'], $user ?? $this->admin);
    }
}
