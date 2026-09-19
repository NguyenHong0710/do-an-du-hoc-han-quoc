<?php

namespace Tests\Feature;

use App\Models\ChuongTrinhTruong;
use App\Models\NguoiDung;
use App\Models\Truong;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\HocSinhSqliteSchema;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class TruongChuongTrinhTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php',
            '2026_09_18_000005_create_nhan_vien_table.php', '2026_09_18_000007_create_truong_table.php',
            '2026_09_19_000004_create_personal_access_tokens_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        HocSinhSqliteSchema::create();
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php');
        TruongSqliteSchema::createCheckedTable('ho_so_du_hoc', '2026_09_18_000009_create_ho_so_du_hoc_table.php');
        DB::table('khu_vuc')->insert(['id' => 1, 'ma_khu_vuc' => 'SEOUL', 'ten_khu_vuc' => 'Seoul']);
        DB::table('he_du_hoc')->insert(['id' => 1, 'ma_he' => 'D2', 'ten_he' => 'Đại học']);
        DB::table('nganh_hoc')->insert(['id' => 1, 'ma_nganh' => 'CNTT', 'ten_nganh' => 'Công nghệ thông tin']);
        Truong::create(['ma_truong' => 'T1', 'ten_truong' => 'Trường Seoul', 'khu_vuc_id' => 1]);
        ChuongTrinhTruong::create($this->programPayload());
    }

    private function account(string $role): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill(['email' => $role.'@duhoc.test', 'password' => 'MatKhau@123',
            'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return $account;
    }

    private function token(string $role = 'ADMIN'): string
    {
        return $this->account($role)->createToken('test')->plainTextToken;
    }

    private function programPayload(array $overrides = []): array
    {
        return array_replace(['ma_chuong_trinh' => 'CT1', 'ten_chuong_trinh' => 'Đại học 2027',
            'truong_id' => 1, 'he_du_hoc_id' => 1, 'nganh_hoc_id' => null,
            'nam_tuyen_sinh' => 2027, 'thang_nhap_hoc' => 3], $overrides);
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    public function test_guest_receives_401_on_all_eight_routes(): void
    {
        foreach (['truong', 'chuong-trinh-truong'] as $resource) {
            foreach ([['GET', ''], ['POST', ''], ['GET', '/1'], ['PUT', '/1']] as [$method, $suffix]) {
                $this->api($method, '/'.$resource.$suffix)->assertUnauthorized()->assertJsonPath('success', false);
            }
        }
    }

    public function test_student_receives_403_on_all_eight_routes(): void
    {
        $token = $this->token('STUDENT');
        foreach (['truong', 'chuong-trinh-truong'] as $resource) {
            foreach ([['GET', ''], ['POST', ''], ['GET', '/1'], ['PUT', '/1']] as [$method, $suffix]) {
                $this->api($method, '/'.$resource.$suffix, [], $token)->assertForbidden()->assertJsonPath('errors', null);
            }
        }
    }

    public function test_staff_can_read_but_cannot_create_or_update(): void
    {
        $token = $this->token('STAFF');
        foreach (['truong', 'chuong-trinh-truong'] as $resource) {
            $this->api('GET', '/'.$resource, [], $token)->assertOk()->assertJsonPath('data.pagination.total', 1);
            $this->api('GET', '/'.$resource.'/1', [], $token)->assertOk()->assertJsonPath('data.id', 1);
            $this->api('POST', '/'.$resource, [], $token)->assertForbidden();
            $this->api('PUT', '/'.$resource.'/1', [], $token)->assertForbidden();
        }
        $this->assertDatabaseCount('truong', 1);
        $this->assertDatabaseCount('chuong_trinh_truong', 1);
    }

    public function test_admin_can_create_update_search_and_read_schools_with_region(): void
    {
        $token = $this->token();
        $response = $this->api('POST', '/truong', ['ma_truong' => 'T2', 'ten_truong' => 'Trường mới',
            'khu_vuc_id' => 1, 'website' => 'https://example.edu', 'thong_tin_ky_tuc_xa' => 'Có ký túc xá'], $token);
        $response->assertCreated()->assertJsonPath('data.khu_vuc.ten_khu_vuc', 'Seoul')->assertJsonPath('data.trang_thai', 'NHAP');
        $id = $response->json('data.id');
        $this->api('PUT', '/truong/'.$id, ['ma_truong' => 'T2', 'ten_truong' => 'Tên đã sửa', 'website' => null], $token)
            ->assertOk()->assertJsonPath('data.ten_truong', 'Tên đã sửa')->assertJsonPath('data.website', null);
        $this->api('GET', '/truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.khu_vuc.id', 1);
        $this->api('GET', '/truong?search='.urlencode('đã sửa').'&khu_vuc_id=1&per_page=1', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $id);
        $this->api('GET', '/truong/999', [], $token)->assertNotFound()->assertJsonPath('errors', null);
        $this->api('POST', '/truong', ['ma_truong' => 'T2', 'ten_truong' => 'Trùng', 'khu_vuc_id' => 1], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('ma_truong');
    }

    public function test_admin_manages_program_fields_and_receives_related_names(): void
    {
        $token = $this->token();
        $payload = $this->programPayload(['ma_chuong_trinh' => 'CT2', 'nganh_hoc_id' => 1,
            'gpa_toi_thieu' => 6.5, 'thang_diem_gpa' => 10, 'topik_toi_thieu' => 0,
            'nam_tot_nghiep_tu' => 2020, 'nam_tot_nghiep_den' => 2026, 'khoang_trong_toi_da' => 36,
            'hoc_phi' => 5000000, 'don_vi_tien' => 'krw', 'chu_ky_hoc_phi' => 'NAM',
            'thong_tin_hoc_bong' => 'Theo xét tuyển', 'ngay_mo_don' => '2026-10-01', 'han_nop_ho_so' => '2026-12-01',
            'dieu_kien_khac' => 'Phỏng vấn', 'can_danh_gia_thu_cong' => true, 'da_xac_minh_day_du' => true,
            'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-09-19', 'trang_thai' => 'CONG_KHAI']);
        $response = $this->api('POST', '/chuong-trinh-truong', $payload, $token);
        $response->assertCreated()->assertJsonPath('data.hoc_phi', '5000000.00')->assertJsonPath('data.don_vi_tien', 'KRW')
            ->assertJsonPath('data.nganh_hoc.ten_nganh', 'Công nghệ thông tin')->assertJsonPath('data.he_du_hoc.ten_he', 'Đại học')
            ->assertJsonPath('data.truong.ten_truong', 'Trường Seoul')->assertJsonPath('data.topik_toi_thieu', 0);
        $id = $response->json('data.id');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['ma_chuong_trinh' => 'CT2', 'thong_tin_hoc_bong' => 'Cập nhật'], $token)
            ->assertOk()->assertJsonPath('data.thong_tin_hoc_bong', 'Cập nhật');
        $this->api('GET', '/chuong-trinh-truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.han_nop_ho_so', '2026-12-01');
        $this->api('GET', '/chuong-trinh-truong?truong_id=1&nganh_hoc_id=1&per_page=1', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->api('GET', '/chuong-trinh-truong/999', [], $token)->assertNotFound();
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['gpa_toi_thieu' => 7], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('da_xac_minh_day_du');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['gpa_toi_thieu' => 7, 'da_xac_minh_day_du' => false], $token)
            ->assertOk()->assertJsonPath('data.da_xac_minh_day_du', false);
    }

    public function test_invalid_foreign_keys_and_cross_field_constraints_return_422(): void
    {
        $token = $this->token();
        $this->api('POST', '/truong', ['ma_truong' => 'BAD', 'ten_truong' => 'Bad', 'khu_vuc_id' => 999], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('khu_vuc_id');
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload([
            'ma_chuong_trinh' => 'BAD', 'truong_id' => 999, 'he_du_hoc_id' => 999, 'nganh_hoc_id' => 999,
            'thang_nhap_hoc' => 13, 'topik_toi_thieu' => 7, 'trang_thai' => 'INVALID',
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors(['truong_id', 'he_du_hoc_id', 'nganh_hoc_id', 'thang_nhap_hoc', 'topik_toi_thieu', 'trang_thai']);
        foreach ([
            [['gpa_toi_thieu' => 8], 'gpa_toi_thieu'],
            [['hoc_phi' => 100], 'hoc_phi'],
            [['nam_tot_nghiep_tu' => 2026, 'nam_tot_nghiep_den' => 2020], 'nam_tot_nghiep_den'],
            [['ngay_mo_don' => '2026-12-01', 'han_nop_ho_so' => '2026-10-01'], 'han_nop_ho_so'],
            [['trang_thai' => 'CONG_KHAI'], 'nguon_du_lieu'],
            [['dieu_kien_khac' => 'Phỏng vấn', 'can_danh_gia_thu_cong' => false], 'can_danh_gia_thu_cong'],
        ] as [$input, $field]) {
            $this->api('PUT', '/chuong-trinh-truong/1', $input, $token)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->api('PUT', '/chuong-trinh-truong/1', ['gpa_toi_thieu' => 8, 'thang_diem_gpa' => 10], $token)->assertOk();
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_diem_gpa' => 4], $token)->assertUnprocessable();
        $this->assertSame('10.00', ChuongTrinhTruong::find(1)->thang_diem_gpa);
    }

    public function test_duplicates_are_rejected_even_with_null_major_and_hidden_program(): void
    {
        $token = $this->token();
        ChuongTrinhTruong::find(1)->update(['trang_thai' => 'AN']);
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'CT-TRUNG']), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('truong_id');
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['thang_nhap_hoc' => 9]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('ma_chuong_trinh');
        $response = $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'CT2', 'nganh_hoc_id' => 1]), $token);
        $response->assertCreated();
        $id = $response->json('data.id');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['nganh_hoc_id' => null], $token)->assertUnprocessable();
        $this->assertSame(1, ChuongTrinhTruong::find($id)->nganh_hoc_id);
        $this->api('PUT', '/chuong-trinh-truong/1', ['ma_chuong_trinh' => 'CT1'], $token)->assertOk();
        $this->assertDatabaseCount('chuong_trinh_truong', 2);
    }

    public function test_used_program_identity_is_protected_but_unused_program_can_move_school(): void
    {
        $token = $this->token();
        $student = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Test']);
        // Test-only reference; no application CRUD is implemented in Stage 3J.
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'HS1', 'hoc_sinh_id' => $student->id,
            'chuong_trinh_truong_id' => 1, 'ngay_bat_dau' => '2026-09-19']);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_nhap_hoc' => 9], $token)->assertUnprocessable();
        $this->api('PUT', '/chuong-trinh-truong/1', ['ten_chuong_trinh' => 'Tên cập nhật'], $token)->assertOk();
        Truong::create(['ma_truong' => 'T2', 'ten_truong' => 'Trường 2', 'khu_vuc_id' => 1]);
        $response = $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'CT2', 'thang_nhap_hoc' => 9]), $token);
        $response->assertCreated();
        $this->api('PUT', '/chuong-trinh-truong/'.$response->json('data.id'), ['truong_id' => 2], $token)
            ->assertOk()->assertJsonPath('data.truong.ten_truong', 'Trường 2');
        $this->assertSame(3, ChuongTrinhTruong::find(1)->thang_nhap_hoc);
    }
}
