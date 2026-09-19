<?php

namespace Tests\Feature;

use App\Models\HocSinh;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\TestCase;

class HocSinhTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php',
            '2026_09_19_000004_create_personal_access_tokens_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        HocSinhSqliteSchema::create();
        DB::table('he_du_hoc')->insert(['id' => 1, 'ma_he' => 'D2', 'ten_he' => 'Đại học']);
        DB::table('nganh_hoc')->insert(['id' => 1, 'ma_nganh' => 'CNTT', 'ten_nganh' => 'Công nghệ thông tin']);
        DB::table('khu_vuc')->insert(['id' => 1, 'ma_khu_vuc' => 'SEOUL', 'ten_khu_vuc' => 'Seoul']);
    }

    private function account(string $role): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill([
            'email' => 'user'.(NguoiDung::count() + 1).'@duhoc.test',
            'password' => 'MatKhau@123', 'role' => $role, 'trang_thai' => 'HOAT_DONG',
        ])->save();

        return $account;
    }

    private function token(string $role = 'ADMIN'): string
    {
        return $this->account($role)->createToken('test')->plainTextToken;
    }

    private function student(array $attributes = []): HocSinh
    {
        return $this->account('STUDENT')->hocSinh()->create(array_replace(['ho_ten' => 'Nguyễn An'], $attributes))->refresh()->load('nguoiDung');
    }

    private function payload(array $attributes = []): array
    {
        return array_replace([
            'email' => 'student@duhoc.test', 'password' => 'HocSinh@123', 'ho_ten' => 'Trần Lan',
        ], $attributes);
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function assertSafe(TestResponse $response): void
    {
        $this->assertDoesNotMatchRegularExpression('/"(?:password|token|tokens|remember_token)"\s*:/', $response->getContent());
        $this->assertStringNotContainsString('HocSinh@123', $response->getContent());
    }

    public function test_guest_cannot_access_any_student_management_route(): void
    {
        foreach ([['GET', '/hoc-sinh'], ['POST', '/hoc-sinh'], ['GET', '/hoc-sinh/1'], ['PUT', '/hoc-sinh/1']] as [$method, $path]) {
            $this->api($method, $path)->assertUnauthorized()->assertJsonPath('success', false);
        }
    }

    public function test_student_cannot_access_any_management_route(): void
    {
        $token = $this->token('STUDENT');
        foreach ([['GET', '/hoc-sinh'], ['POST', '/hoc-sinh'], ['GET', '/hoc-sinh/1'], ['PUT', '/hoc-sinh/1']] as [$method, $path]) {
            $this->api($method, $path, [], $token)->assertForbidden()->assertJsonPath('success', false);
        }
    }

    public function test_admin_and_staff_can_list_search_filter_and_paginate(): void
    {
        $first = $this->student(['ho_ten' => 'Lan', 'he_du_hoc_mong_muon_id' => 1]);
        $second = $this->student();
        foreach (['ADMIN', 'STAFF'] as $role) {
            $token = $this->token($role);
            $response = $this->api('GET', '/hoc-sinh?per_page=1', [], $token);
            $response->assertOk()->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.items.0.id', $second->id);
            $this->assertSafe($response);
            $this->api('GET', '/hoc-sinh?search=Lan&he_du_hoc_mong_muon_id=1', [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $first->id);
            $this->api('GET', '/hoc-sinh?search='.urlencode($second->nguoiDung->email), [], $token)
                ->assertOk()->assertJsonPath('data.items.0.id', $second->id);
        }
    }

    public function test_admin_and_staff_create_both_records_with_student_role_and_hashed_password(): void
    {
        foreach (['ADMIN', 'STAFF'] as $role) {
            $token = $this->token($role);
            $response = $this->api('POST', '/hoc-sinh', $this->payload([
                'email' => ' '.$role.'@DUHOC.TEST ', 'ngay_sinh' => '2005-01-02', 'gioi_tinh' => 'NU',
                'diem_trung_binh' => 8.5, 'thang_diem_gpa' => 10, 'trinh_do_topik' => 0,
                'nam_tot_nghiep' => 2023, 'thoi_diem_khai_bao' => '2026-09-19',
                'he_du_hoc_mong_muon_id' => 1, 'nganh_mong_muon_id' => 1, 'khu_vuc_mong_muon_id' => 1,
            ]), $token);
            $response->assertCreated()->assertJsonPath('data.nguoi_dung.role', 'STUDENT')
                ->assertJsonPath('data.nguoi_dung.email', strtolower($role).'@duhoc.test')
                ->assertJsonPath('data.diem_trung_binh', '8.50')->assertJsonPath('data.trinh_do_topik', 0);
            $this->assertSafe($response);
            $student = HocSinh::findOrFail($response->json('data.id'));
            $this->assertTrue(Hash::check('HocSinh@123', $student->nguoiDung->password));
            $this->assertSame($student->nguoi_dung_id, $response->json('data.nguoi_dung.id'));
        }
        $this->assertDatabaseCount('nguoi_dung', 4);
        $this->assertDatabaseCount('hoc_sinh', 2);
    }

    public function test_duplicate_email_cccd_and_invalid_schema_values_return_422(): void
    {
        $token = $this->token();
        $existing = $this->student(['cccd' => '001234567890']);
        $this->api('POST', '/hoc-sinh', $this->payload([
            'email' => strtoupper($existing->nguoiDung->email), 'cccd' => $existing->cccd,
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors(['email', 'cccd']);
        $this->api('POST', '/hoc-sinh', $this->payload([
            'role' => 'ADMIN', 'nguoi_dung_id' => 1, 'gioi_tinh' => 'INVALID', 'trinh_do_topik' => 7,
            'he_du_hoc_mong_muon_id' => 999, 'nganh_mong_muon_id' => 999, 'khu_vuc_mong_muon_id' => 999,
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors([
            'role', 'nguoi_dung_id', 'gioi_tinh', 'trinh_do_topik',
            'he_du_hoc_mong_muon_id', 'nganh_mong_muon_id', 'khu_vuc_mong_muon_id',
        ]);
        $this->api('POST', '/hoc-sinh', $this->payload(['diem_trung_binh' => 8]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['diem_trung_binh', 'thoi_diem_khai_bao']);
        $this->api('POST', '/hoc-sinh', $this->payload([
            'diem_trung_binh' => 5, 'thang_diem_gpa' => 4, 'nam_tot_nghiep' => 2027, 'thoi_diem_khai_bao' => '2026-09-19',
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors(['diem_trung_binh', 'nam_tot_nghiep']);
        $this->assertDatabaseCount('nguoi_dung', 2);
        $this->assertDatabaseCount('hoc_sinh', 1);
    }

    public function test_detail_returns_related_names_without_secrets_and_missing_id_returns_404(): void
    {
        $token = $this->token('STAFF');
        $student = $this->student(['he_du_hoc_mong_muon_id' => 1, 'nganh_mong_muon_id' => 1, 'khu_vuc_mong_muon_id' => 1]);
        $response = $this->api('GET', '/hoc-sinh/'.$student->id, [], $token);
        $response->assertOk()->assertJsonPath('data.he_du_hoc_mong_muon.ten_he', 'Đại học')
            ->assertJsonPath('data.nganh_mong_muon.ten_nganh', 'Công nghệ thông tin')
            ->assertJsonPath('data.khu_vuc_mong_muon.ten_khu_vuc', 'Seoul');
        $this->assertSafe($response);
        $this->api('GET', '/hoc-sinh/999', [], $token)->assertNotFound()->assertJsonPath('errors', null);
    }

    public function test_update_preserves_password_validates_final_gpa_and_prevents_role_changes(): void
    {
        $student = $this->student(['cccd' => '001234567890', 'diem_trung_binh' => 8, 'thang_diem_gpa' => 10, 'thoi_diem_khai_bao' => '2026-09-19']);
        $other = $this->student();
        $hash = $student->nguoiDung->password;
        foreach (['ADMIN', 'STAFF'] as $role) {
            $token = $this->token($role);
            $response = $this->api('PUT', '/hoc-sinh/'.$student->id, [
                'email' => $student->nguoiDung->email, 'cccd' => $student->cccd, 'ho_ten' => 'Đã cập nhật',
                'nganh_mong_muon_id' => 1,
            ], $token);
            $response->assertOk()->assertJsonPath('data.ho_ten', 'Đã cập nhật');
            $this->assertSafe($response);
            $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        }
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['email' => $other->nguoiDung->email, 'role' => 'STAFF'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role']);
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['thang_diem_gpa' => 4], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('diem_trung_binh');
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['thoi_diem_khai_bao' => null], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thoi_diem_khai_bao');
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['email' => 'new@duhoc.test', 'password' => null], $token)
            ->assertOk()->assertJsonPath('data.nguoi_dung.email', 'new@duhoc.test');
        $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['password' => 'MatKhauMoi@123'], $token)->assertOk();
        $this->assertTrue(Hash::check('MatKhauMoi@123', $student->nguoiDung->fresh()->password));
        $this->assertSame('STUDENT', $student->nguoiDung->fresh()->role);
    }

    public function test_failure_saving_student_rolls_back_account_creation_and_update(): void
    {
        $token = $this->token();
        $student = $this->student();
        $this->withoutExceptionHandling();
        HocSinh::saving(function () {
            throw new RuntimeException('Student save failed');
        });
        try {
            foreach ([['POST', '/hoc-sinh', $this->payload()], ['PUT', '/hoc-sinh/'.$student->id, ['email' => 'rollback@duhoc.test', 'ho_ten' => 'Changed']]] as [$method, $path, $data]) {
                try {
                    $this->api($method, $path, $data, $token);
                    $this->fail('Expected student save failure.');
                } catch (RuntimeException $exception) {
                    $this->assertSame('Student save failed', $exception->getMessage());
                }
            }
        } finally {
            HocSinh::flushEventListeners();
        }
        $this->assertDatabaseCount('nguoi_dung', 2);
        $this->assertDatabaseCount('hoc_sinh', 1);
        $this->assertSame($student->nguoiDung->email, $student->nguoiDung->fresh()->email);
        $this->assertSame($student->ho_ten, $student->fresh()->ho_ten);
    }
}
