<?php

namespace Tests\Feature;

use App\Models\HocSinh;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class HocSinhTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php'] as $file) {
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
        return app('tymon.jwt')->fromUser($this->account($role));
    }

    private function student(array $attributes = []): HocSinh
    {
        return $this->account('STUDENT')->hocSinh()->create(array_replace(['ho_ten' => 'Nguyễn An'], $attributes))->refresh()->load('nguoiDung');
    }

    private function payload(array $attributes = []): array
    {
        return array_replace([
            'email' => 'student@duhoc.test', 'password' => 'HocSinh@123',
            'password_confirmation' => 'HocSinh@123', 'ho_ten' => 'Trần Lan',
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
        foreach ([['GET', '/hoc-sinh'], ['POST', '/hoc-sinh'], ['GET', '/hoc-sinh/1'], ['PUT', '/hoc-sinh/1'], ['PATCH', '/hoc-sinh/1/trang-thai']] as [$method, $path]) {
            $this->api($method, $path)->assertUnauthorized()->assertJsonPath('success', false);
        }
    }

    public function test_staff_and_student_cannot_access_any_management_route(): void
    {
        $student = $this->student();
        foreach (['STAFF', 'STUDENT'] as $role) {
            $token = $this->token($role);
            foreach ([['GET', '/hoc-sinh'], ['POST', '/hoc-sinh'], ['GET', '/hoc-sinh/'.$student->id], ['PUT', '/hoc-sinh/'.$student->id], ['PATCH', '/hoc-sinh/'.$student->id.'/trang-thai']] as [$method, $path]) {
                $this->api($method, $path, $this->payload(), $token)->assertForbidden()->assertJsonPath('success', false);
            }
        }
    }

    public function test_admin_can_list_search_filter_and_paginate(): void
    {
        $first = $this->student(['ho_ten' => 'Lan', 'he_du_hoc_mong_muon_id' => 1]);
        $second = $this->student();
        $token = $this->token();
        $response = $this->api('GET', '/hoc-sinh?per_page=1', [], $token);
        $response->assertOk()->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.items.0.id', $second->id);
        $this->assertSafe($response);
        $this->api('GET', '/hoc-sinh?search=Lan&he_du_hoc_mong_muon_id=1', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $first->id);
        $this->api('GET', '/hoc-sinh?search='.urlencode($second->nguoiDung->email), [], $token)
            ->assertOk()->assertJsonPath('data.items.0.id', $second->id);
        $this->api('GET', '/hoc-sinh?per_page=1&page=2', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.items.0.id', $first->id);
    }

    public function test_admin_creates_both_records_with_student_role_and_hashed_password(): void
    {
        $token = $this->token();
        $response = $this->api('POST', '/hoc-sinh', $this->payload([
            'email' => ' NEW@DUHOC.TEST ', 'ngay_sinh' => '2005-01-02', 'gioi_tinh' => 'NU',
            'diem_trung_binh' => 8.5, 'thang_diem_gpa' => 10, 'trinh_do_topik' => 0,
            'nam_tot_nghiep' => 2023, 'thoi_diem_khai_bao' => '2026-09-19',
            'he_du_hoc_mong_muon_id' => 1, 'nganh_mong_muon_id' => 1, 'khu_vuc_mong_muon_id' => 1,
        ]), $token);
        $response->assertCreated()->assertJsonPath('data.nguoi_dung.role', 'STUDENT')
            ->assertJsonPath('data.nguoi_dung.email', 'new@duhoc.test')
            ->assertJsonPath('data.nguoi_dung.trang_thai', 'HOAT_DONG')
            ->assertJsonPath('data.diem_trung_binh', '8.50')->assertJsonPath('data.trinh_do_topik', 0);
        $this->assertSafe($response);
        $student = HocSinh::findOrFail($response->json('data.id'));
        $this->assertTrue(Hash::check('HocSinh@123', $student->nguoiDung->password));
        $this->assertSame($student->nguoi_dung_id, $response->json('data.nguoi_dung.id'));
        $this->assertDatabaseCount('nguoi_dung', 2);
        $this->assertDatabaseCount('hoc_sinh', 1);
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
        $token = $this->token();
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
        $token = $this->token();
        $response = $this->api('PUT', '/hoc-sinh/'.$student->id, [
            'phien_ban_hien_tai' => 0,
            'email' => $student->nguoiDung->email, 'cccd' => $student->cccd, 'ho_ten' => 'Đã cập nhật',
            'nganh_mong_muon_id' => 1,
        ], $token);
        $response->assertOk()->assertJsonPath('data.ho_ten', 'Đã cập nhật');
        $this->assertSafe($response);
        $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['email' => $other->nguoiDung->email, 'role' => 'STAFF', 'nguoi_dung_id' => $other->nguoi_dung_id], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'role', 'nguoi_dung_id']);
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['thang_diem_gpa' => 4, 'phien_ban_hien_tai' => 1], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('diem_trung_binh');
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['thoi_diem_khai_bao' => null, 'phien_ban_hien_tai' => 1], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thoi_diem_khai_bao');
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['email' => 'new@duhoc.test', 'phien_ban_hien_tai' => 1], $token)
            ->assertOk()->assertJsonPath('data.nguoi_dung.email', 'new@duhoc.test');
        $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        foreach ([null, '', 'MatKhauMoi@123'] as $password) {
            $this->api('PUT', '/hoc-sinh/'.$student->id, ['password' => $password], $token)
                ->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['password_confirmation' => 'MatKhauMoi@123'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('password_confirmation');
        $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        $this->assertSame($student->nguoi_dung_id, $student->fresh()->nguoi_dung_id);
        $this->assertDatabaseCount('hoc_sinh', 2);
        $this->assertSame('STUDENT', $student->nguoiDung->fresh()->role);
    }

    public function test_search_trims_phone_and_escapes_wildcards_and_combines_status_filter(): void
    {
        $token = $this->token();
        $first = $this->student(['ho_ten' => 'Lan 100%_!', 'so_dien_thoai' => '0912345678']);
        $second = $this->student(['ho_ten' => 'Lan khác', 'so_dien_thoai' => '0987654321']);
        $second->nguoiDung->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        foreach (['  091234  ', '%_!'] as $search) {
            $this->api('GET', '/hoc-sinh?search='.urlencode($search), [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $first->id);
        }
        $this->api('GET', '/hoc-sinh?search=Lan&trang_thai=BI_KHOA', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $second->id);
        $this->api('GET', '/hoc-sinh?search=%20%20&trang_thai=', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 2);
        $this->api('GET', '/hoc-sinh?search=missing', [], $token)->assertOk()->assertJsonPath('data.items', []);
        $this->api('GET', '/hoc-sinh?'.http_build_query(['search' => str_repeat('a', 256), 'trang_thai' => 'INVALID', 'page' => 0, 'per_page' => 101]), [], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'trang_thai', 'page', 'per_page']);
    }

    public function test_creation_requires_confirmation_and_allows_unknown_optional_fields(): void
    {
        $token = $this->token();
        $this->api('POST', '/hoc-sinh', $this->payload(['password_confirmation' => 'Wrong@123']), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $payload = $this->payload();
        unset($payload['password_confirmation']);
        $this->api('POST', '/hoc-sinh', $payload, $token)
            ->assertUnprocessable()->assertJsonValidationErrors('password_confirmation');
        $this->assertDatabaseCount('hoc_sinh', 0);
        $this->api('POST', '/hoc-sinh', $this->payload(), $token)->assertCreated()
            ->assertJsonPath('data.diem_trung_binh', null)->assertJsonPath('data.thang_diem_gpa', null)
            ->assertJsonPath('data.trinh_do_topik', null)->assertJsonPath('data.ngay_sinh', null)
            ->assertJsonPath('data.he_du_hoc_mong_muon_id', null);
    }

    public function test_registered_student_is_reused_without_duplicate_account_or_study_file(): void
    {
        // Reuse real migrations through the existing SQLite adapter, only in memory.
        foreach (['2026_09_18_000005_create_nhan_vien_table.php', '2026_09_18_000007_create_truong_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php');
        TruongSqliteSchema::createCheckedTable('ho_so_du_hoc', '2026_09_18_000009_create_ho_so_du_hoc_table.php');
        $token = $this->token();
        $this->api('POST', '/register', $this->payload())->assertCreated();
        $student = HocSinh::sole()->load('nguoiDung');
        $hash = $student->nguoiDung->password;
        $this->api('GET', '/hoc-sinh?search=student%40duhoc.test', [], $token)
            ->assertOk()->assertJsonPath('data.items.0.id', $student->id);
        $this->api('POST', '/hoc-sinh', $this->payload(['email' => ' STUDENT@DUHOC.TEST ']), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('nguoi_dung', 2);
        $this->assertDatabaseCount('hoc_sinh', 1);
        $this->assertDatabaseCount('ho_so_du_hoc', 0);

        $this->api('POST', '/hoc-sinh', $this->payload(['email' => 'another@duhoc.test']), $token)->assertCreated();
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'HS-TEST', 'hoc_sinh_id' => $student->id, 'ngay_bat_dau' => '2026-01-01']);
        $studyFile = (array) DB::table('ho_so_du_hoc')->first();
        $this->api('PUT', '/hoc-sinh/'.$student->id, ['dia_chi' => 'Địa chỉ bổ sung', 'phien_ban_hien_tai' => 0], $token)->assertOk();
        $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        $this->assertSame($studyFile, (array) DB::table('ho_so_du_hoc')->first());
        $this->assertDatabaseCount('hoc_sinh', 2);
        $this->assertDatabaseCount('ho_so_du_hoc', 1);
    }

    public function test_duplicate_non_student_email_never_discloses_or_modifies_that_account(): void
    {
        $token = $this->token();
        foreach (['ADMIN', 'STAFF'] as $role) {
            $account = $this->account($role);
            $before = $account->refresh()->getAttributes();
            $response = $this->api('POST', '/hoc-sinh', $this->payload(['email' => $account->email]), $token)
                ->assertUnprocessable()->assertJsonValidationErrors('email');
            $this->assertSame(['success', 'message', 'errors'], array_keys($response->json()));
            $this->assertStringNotContainsString($role, $response->getContent());
            $this->assertStringNotContainsString($account->email, $response->getContent());
            $this->assertSame($before, $account->fresh()->getAttributes());
            $this->api('GET', '/hoc-sinh?search='.urlencode($account->email), [], $token)
                ->assertOk()->assertJsonPath('data.items', []);
        }
        $this->assertDatabaseCount('hoc_sinh', 0);
    }

    public function test_lock_revokes_all_tokens_and_unlock_requires_a_fresh_login(): void
    {
        $token = $this->token();
        $student = $this->student();
        $profile = $student->getAttributes();
        $hash = $student->nguoiDung->password;
        $first = app('tymon.jwt')->fromUser($student->nguoiDung);
        $second = app('tymon.jwt')->fromUser($student->nguoiDung);
        $other = app('tymon.jwt')->fromUser($this->student()->nguoiDung);
        $path = '/hoc-sinh/'.$student->id.'/trang-thai';
        foreach ([1, 2] as $attempt) {
            $response = $this->api('PATCH', $path, ['trang_thai' => 'BI_KHOA'], $token)
                ->assertOk()->assertJsonPath('data.nguoi_dung.trang_thai', 'BI_KHOA');
            $this->assertSafe($response);
        }
        $this->api('POST', '/login', ['email' => $student->nguoiDung->email, 'password' => 'MatKhau@123'])->assertForbidden();
        $this->api('GET', '/me', [], $first)->assertUnauthorized();
        $this->api('GET', '/me', [], $second)->assertUnauthorized();
        $this->api('GET', '/me', [], $token)->assertOk();
        $this->api('GET', '/me', [], $other)->assertOk();
        foreach ([1, 2] as $attempt) {
            $this->api('PATCH', $path, ['trang_thai' => 'HOAT_DONG'], $token)
                ->assertOk()->assertJsonPath('data.nguoi_dung.trang_thai', 'HOAT_DONG');
        }
        $this->api('GET', '/me', [], $first)->assertUnauthorized();
        $this->api('GET', '/me', [], $second)->assertUnauthorized();
        $newToken = $this->api('POST', '/login', ['email' => $student->nguoiDung->email, 'password' => 'MatKhau@123'])
            ->assertOk()->json('data.token');
        $this->api('GET', '/me', [], $newToken)->assertOk()->assertJsonPath('data.nguoi_dung.id', $student->nguoi_dung_id);
        $this->assertSame($profile, $student->fresh()->getAttributes());
        $this->assertSame($hash, $student->nguoiDung->fresh()->password);
        $this->assertDatabaseCount('hoc_sinh', 2);
        $this->assertDatabaseCount('nguoi_dung', 3);
    }

    public function test_status_validation_and_non_student_targets_are_protected(): void
    {
        $token = $this->token();
        $student = $this->student();
        $path = '/hoc-sinh/'.$student->id.'/trang-thai';
        foreach ([[], ['trang_thai' => 'INVALID']] as $payload) {
            $this->api('PATCH', $path, $payload, $token)->assertUnprocessable()->assertJsonValidationErrors('trang_thai');
        }
        $this->api('PATCH', $path, ['trang_thai' => 'BI_KHOA', 'role' => 'ADMIN', 'nguoi_dung_id' => 1, 'password' => 'Other@123'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['role', 'nguoi_dung_id', 'password']);
        $this->assertSame('HOAT_DONG', $student->nguoiDung->fresh()->trang_thai);
        $this->api('PATCH', '/hoc-sinh/999/trang-thai', ['trang_thai' => 'BI_KHOA'], $token)->assertNotFound();
        foreach (['ADMIN', 'STAFF'] as $role) {
            $profile = $this->account($role)->hocSinh()->create(['ho_ten' => 'Không phải học sinh']);
            $this->api('GET', '/hoc-sinh/'.$profile->id, [], $token)->assertNotFound();
            $this->api('PUT', '/hoc-sinh/'.$profile->id, ['ho_ten' => 'Đổi tên'], $token)->assertNotFound();
            $this->api('PATCH', '/hoc-sinh/'.$profile->id.'/trang-thai', ['trang_thai' => 'BI_KHOA'], $token)->assertNotFound();
            $this->assertSame('HOAT_DONG', $profile->nguoiDung->fresh()->trang_thai);
        }
        $this->api('GET', '/hoc-sinh', [], $token)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->api('DELETE', '/hoc-sinh/'.$student->id, [], $token)->assertStatus(405);
        $this->assertNotNull($student->fresh());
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
            foreach ([['POST', '/hoc-sinh', $this->payload()], ['PUT', '/hoc-sinh/'.$student->id, ['email' => 'rollback@duhoc.test', 'ho_ten' => 'Changed', 'phien_ban_hien_tai' => 0]]] as [$method, $path, $data]) {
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
