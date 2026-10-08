<?php

namespace Tests\Feature;

use App\Models\HocSinh;
use App\Models\NguoiDung;
use App\Support\QuyTacHoSoHocSinh;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class HoSoCaNhanTest extends TestCase
{
    private const PROFILE = '/student/ho-so-ca-nhan';

    private HocSinh $student;

    private string $studentToken;

    private string $adminToken;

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
        $account = $this->account('STUDENT');
        $this->student = $account->hocSinh()->create(['ho_ten' => 'Nguyễn An'])->refresh();
        $this->studentToken = app('tymon.jwt')->fromUser($account);
        $this->adminToken = app('tymon.jwt')->fromUser($this->account('ADMIN'));
    }

    private function account(string $role): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill(['email' => 'user'.(NguoiDung::count() + 1).'@profile.test',
            'password' => 'MatKhau@123', 'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return $account;
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function permission(bool $allow, int $version): TestResponse
    {
        return $this->api('PATCH', '/hoc-sinh/'.$this->student->id.'/quyen-chinh-sua', [
            'cho_phep_chinh_sua' => $allow, 'phien_ban_hien_tai' => $version,
        ], $this->adminToken);
    }

    private function draft(array $data, int $version): TestResponse
    {
        return $this->api('PATCH', self::PROFILE, ['phien_ban_hien_tai' => $version, ...$data], $this->studentToken);
    }

    private function complete(array $data, int $version): TestResponse
    {
        return $this->api('POST', self::PROFILE.'/hoan-tat', ['phien_ban_hien_tai' => $version, ...$data], $this->studentToken);
    }

    private function personal(): array
    {
        return ['ho_ten' => 'Nguyễn An', 'ngay_sinh' => '2005-01-02', 'gioi_tinh' => 'NU',
            'cccd' => '001234567890', 'so_dien_thoai' => '0912345678', 'dia_chi' => 'Hà Nội',
            'nguoi_lien_he' => 'Nguyễn Bình', 'so_dien_thoai_nguoi_lien_he' => '0987654321'];
    }

    public function test_student_reads_only_own_profile_even_when_editing_is_locked(): void
    {
        $other = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Người khác', 'cccd' => 'PRIVATE']);
        $response = $this->api('GET', self::PROFILE, [], $this->studentToken)->assertOk()
            ->assertJsonPath('data.id', $this->student->id)->assertJsonPath('data.cho_phep_chinh_sua', false)
            ->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 0)
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringNotContainsString('PRIVATE', $response->getContent());
        $this->assertDoesNotMatchRegularExpression('/"(?:password|token|remember_token)"\s*:/', $response->getContent());
        foreach (['id', 'hoc_sinh_id', 'nguoi_dung_id'] as $field) {
            foreach ([self::PROFILE, self::PROFILE.'/danh-muc'] as $path) {
                $this->api('GET', $path.'?'.$field.'='.$other->id, [], $this->studentToken)
                    ->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->api('GET', self::PROFILE.'/'.$other->id, [], $this->studentToken)->assertNotFound();
        $this->draft(['ho_ten' => 'Not saved'], 0)->assertForbidden();
        $this->complete($this->personal(), 0)->assertForbidden();
        $this->assertSame('Nguyễn An', $this->student->fresh()->ho_ten);
    }

    public function test_guest_admin_and_staff_cannot_use_student_endpoints(): void
    {
        foreach ([null, $this->adminToken, app('tymon.jwt')->fromUser($this->account('STAFF'))] as $token) {
            foreach ([['GET', self::PROFILE], ['PATCH', self::PROFILE], ['POST', self::PROFILE.'/hoan-tat'], ['GET', self::PROFILE.'/danh-muc']] as [$method, $path]) {
                $this->api($method, $path, [], $token)->assertStatus($token ? 403 : 401);
            }
        }
        $path = '/hoc-sinh/'.$this->student->id.'/quyen-chinh-sua';
        foreach ([null, $this->studentToken, app('tymon.jwt')->fromUser($this->account('STAFF'))] as $token) {
            $this->api('PATCH', $path, ['cho_phep_chinh_sua' => true, 'phien_ban_hien_tai' => 0], $token)->assertStatus($token ? 403 : 401);
        }
    }

    public function test_missing_profile_is_not_created_by_read_or_write(): void
    {
        $token = app('tymon.jwt')->fromUser($this->account('STUDENT'));
        foreach ([['GET', self::PROFILE], ['GET', self::PROFILE.'/danh-muc'], ['PATCH', self::PROFILE], ['POST', self::PROFILE.'/hoan-tat']] as [$method, $path]) {
            $this->api($method, $path, ['phien_ban_hien_tai' => 0], $token)->assertNotFound();
        }
        $this->assertDatabaseCount('hoc_sinh', 1);
    }

    public function test_admin_controls_permission_without_revoking_jwt_or_losing_drafts(): void
    {
        $accountBefore = $this->student->nguoiDung->getAttributes();
        $this->permission(true, 0)->assertOk()->assertJsonPath('data.phien_ban_ho_so', 1);
        $this->permission(true, 1)->assertOk()->assertJsonPath('data.phien_ban_ho_so', 1);
        $this->draft(['dia_chi' => 'Bản nháp'], 1)->assertOk()->assertJsonPath('data.phien_ban_ho_so', 2);
        $this->draft(['nguoi_lien_he' => 'Người thân'], 2)->assertOk()->assertJsonPath('data.dia_chi', 'Bản nháp')
            ->assertJsonPath('data.phien_ban_ho_so', 3)->assertJsonPath('data.hoan_tat_luc', null);
        $this->permission(false, 3)->assertOk()->assertJsonPath('data.phien_ban_ho_so', 4);
        $this->draft(['dia_chi' => 'Đang nhập khi Admin khóa'], 3)->assertForbidden()->assertJsonPath('success', false);
        $this->complete($this->personal(), 3)->assertForbidden();
        $this->permission(false, 4)->assertOk()->assertJsonPath('data.phien_ban_ho_so', 4);
        $this->api('GET', '/me', [], $this->studentToken)->assertOk();
        $this->api('GET', self::PROFILE, [], $this->studentToken)->assertOk()->assertJsonPath('data.dia_chi', 'Bản nháp');
        $this->assertSame($accountBefore, $this->student->nguoiDung->fresh()->getAttributes());
    }

    public function test_completion_requires_each_personal_field_and_validation_is_atomic(): void
    {
        $this->permission(true, 0)->assertOk();
        foreach (QuyTacHoSoHocSinh::BAT_BUOC_HOAN_TAT as $field) {
            $data = array_replace($this->personal(), [$field => null, 'ghi_chu_nguyen_vong' => 'Must not be saved']);
            $this->complete($data, 1)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->assertNull($this->student->fresh()->ghi_chu_nguyen_vong);
            $this->assertNull($this->student->fresh()->hoan_tat_luc);
            $this->assertSame(1, $this->student->fresh()->phien_ban_ho_so);
            $this->assertTrue($this->student->fresh()->cho_phep_chinh_sua);
        }
    }

    public function test_completion_saves_final_edits_locks_and_reopening_allows_completion_again(): void
    {
        $this->permission(true, 0)->assertOk();
        $this->draft($this->personal(), 1)->assertOk();
        $response = $this->complete(['dia_chi' => 'Địa chỉ cuối cùng'], 2)->assertOk()
            ->assertJsonPath('data.dia_chi', 'Địa chỉ cuối cùng')->assertJsonPath('data.cho_phep_chinh_sua', false)
            ->assertJsonPath('data.phien_ban_ho_so', 3)->assertJsonPath('data.nam_tot_nghiep', null)
            ->assertJsonPath('data.trinh_do_topik', null)->assertJsonPath('data.nganh_mong_muon_id', null);
        $this->assertNotNull($response->json('data.hoan_tat_luc'));
        $this->draft(['ho_ten' => 'Sửa lén'], 3)->assertForbidden();
        $this->complete([], 3)->assertForbidden();
        $this->api('GET', '/me', [], $this->studentToken)->assertOk();
        $this->permission(true, 3)->assertOk()->assertJsonPath('data.hoan_tat_luc', null)
            ->assertJsonPath('data.dia_chi', 'Địa chỉ cuối cùng')->assertJsonPath('data.phien_ban_ho_so', 4);
        $this->complete(['nguoi_lien_he' => 'Người liên hệ mới'], 4)->assertOk()
            ->assertJsonPath('data.cho_phep_chinh_sua', false)->assertJsonPath('data.phien_ban_ho_so', 5);
    }

    public function test_admin_valid_profile_changes_email_only_and_noop_preserve_completion_time(): void
    {
        $this->permission(true, 0)->assertOk();
        $timestamp = $this->complete($this->personal(), 1)->assertOk()->json('data.hoan_tat_luc');
        $this->travel(1)->hours();
        $path = '/hoc-sinh/'.$this->student->id;
        $this->api('PUT', $path, ['email' => 'changed@profile.test', 'phien_ban_hien_tai' => 2], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', $timestamp)->assertJsonPath('data.phien_ban_ho_so', 3);
        $this->api('PUT', $path, [...$this->personal(), 'phien_ban_hien_tai' => 3], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', $timestamp)->assertJsonPath('data.phien_ban_ho_so', 3);
        $this->api('PUT', $path, ['dia_chi' => 'Admin bổ sung', 'phien_ban_hien_tai' => 3], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', $timestamp)->assertJsonPath('data.cho_phep_chinh_sua', false)
            ->assertJsonPath('data.phien_ban_ho_so', 4);
        $this->draft(['dia_chi' => 'Student'], 4)->assertForbidden();
    }

    public function test_admin_removing_each_nullable_required_field_clears_completion_and_restoring_it_completes_again(): void
    {
        $this->permission(true, 0)->assertOk();
        $this->complete($this->personal(), 1)->assertOk();
        $version = 2;
        foreach (array_diff(QuyTacHoSoHocSinh::BAT_BUOC_HOAN_TAT, ['ho_ten']) as $field) {
            $this->api('PUT', '/hoc-sinh/'.$this->student->id, [$field => null, 'phien_ban_hien_tai' => $version++], $this->adminToken)
                ->assertOk()->assertJsonPath('data.'.$field, null)->assertJsonPath('data.hoan_tat_luc', null)
                ->assertJsonPath('data.cho_phep_chinh_sua', false)->assertJsonPath('data.phien_ban_ho_so', $version);
            $this->travel(1)->hours();
            $this->api('PUT', '/hoc-sinh/'.$this->student->id, [$field => $this->personal()[$field], 'phien_ban_hien_tai' => $version++], $this->adminToken)
                ->assertOk()->assertJsonPath('data.hoan_tat_luc', now()->toIso8601String())
                ->assertJsonPath('data.cho_phep_chinh_sua', false)->assertJsonPath('data.phien_ban_ho_so', $version);
        }
        // Name remains non-nullable under the existing update validation and DB schema.
        $before = $this->student->fresh()->getAttributes();
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['ho_ten' => null, 'phien_ban_hien_tai' => $version], $this->adminToken)
            ->assertUnprocessable()->assertJsonValidationErrors('ho_ten');
        $this->assertSame($before, $this->student->fresh()->getAttributes());
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['dia_chi' => '   ', 'phien_ban_hien_tai' => $version], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', null);
    }

    public function test_admin_completes_an_incomplete_profile_without_opening_student_permission(): void
    {
        $this->travelTo(now()->startOfSecond());
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, [...$this->personal(), 'phien_ban_hien_tai' => 0], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', now()->toIso8601String())
            ->assertJsonPath('data.cho_phep_chinh_sua', false)->assertJsonPath('data.phien_ban_ho_so', 1)
            ->assertJsonPath('data.trinh_do_topik', null)->assertJsonPath('data.nam_tot_nghiep', null)
            ->assertJsonPath('data.nganh_mong_muon_id', null);
        $this->draft(['dia_chi' => 'Not allowed'], 1)->assertForbidden();
        $before = $this->student->fresh()->getAttributes();
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['dia_chi' => null, 'phien_ban_hien_tai' => 0], $this->adminToken)->assertConflict();
        $this->assertSame($before, $this->student->fresh()->getAttributes());
    }

    public function test_reopening_still_requires_student_completion_and_email_only_does_not_complete_a_draft(): void
    {
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, [...$this->personal(), 'phien_ban_hien_tai' => 0], $this->adminToken)->assertOk();
        $this->permission(true, 1)->assertOk()->assertJsonPath('data.hoan_tat_luc', null)
            ->assertJsonPath('data.dia_chi', $this->personal()['dia_chi'])->assertJsonPath('data.cho_phep_chinh_sua', true);
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, [...$this->personal(), 'email' => 'email-only@profile.test', 'phien_ban_hien_tai' => 2], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 3);
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, [...$this->personal(), 'phien_ban_hien_tai' => 3], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 3);
        $this->draft(['dia_chi' => 'Bổ sung sau khi mở lại'], 3)->assertOk()->assertJsonPath('data.hoan_tat_luc', null);
        $this->travel(1)->hours();
        $this->complete([], 4)->assertOk()->assertJsonPath('data.hoan_tat_luc', now()->toIso8601String())
            ->assertJsonPath('data.cho_phep_chinh_sua', false)->assertJsonPath('data.phien_ban_ho_so', 5);
    }

    public function test_admin_invalid_values_are_rejected_without_changing_completion_data_or_version(): void
    {
        $invalidCases = [
            ['ngay_sinh' => '2999-01-01'], ['gioi_tinh' => 'INVALID'], ['so_dien_thoai' => str_repeat('1', 21)],
            ['trinh_do_topik' => 7], ['trinh_do_topik' => 0, 'thoi_diem_khai_bao' => null],
            ['diem_trung_binh' => 8, 'thang_diem_gpa' => 4, 'thoi_diem_khai_bao' => '2026-01-01'],
            ['nam_tot_nghiep' => 2027, 'thoi_diem_khai_bao' => '2026-01-01'], ['nganh_mong_muon_id' => 999],
        ];
        foreach ([0, 1] as $version) {
            $before = $this->student->fresh()->getAttributes();
            foreach ($invalidCases as $invalid) {
                $this->api('PUT', '/hoc-sinh/'.$this->student->id, [...$this->personal(), ...$invalid, 'phien_ban_hien_tai' => $version], $this->adminToken)
                    ->assertUnprocessable();
                $this->assertSame($before, $this->student->fresh()->getAttributes());
            }
            if ($version === 0) {
                $this->api('PUT', '/hoc-sinh/'.$this->student->id, [...$this->personal(), 'phien_ban_hien_tai' => 0], $this->adminToken)->assertOk();
            }
        }
    }

    public function test_admin_does_not_mark_complete_when_unchanged_legacy_data_is_invalid(): void
    {
        $this->student->forceFill([...$this->personal(), 'ngay_sinh' => '2999-01-01'])->save();
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['dia_chi' => 'Admin sửa trường khác', 'phien_ban_hien_tai' => 0], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.cho_phep_chinh_sua', false);
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['ngay_sinh' => $this->personal()['ngay_sinh'], 'phien_ban_hien_tai' => 1], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', now()->toIso8601String());
    }

    public function test_completion_before_admin_lock_requires_refresh_and_manual_lock_preserves_completion(): void
    {
        $this->permission(true, 0)->assertOk();
        $timestamp = $this->complete($this->personal(), 1)->assertOk()->json('data.hoan_tat_luc');
        $this->permission(false, 1)->assertConflict();
        $this->permission(false, 2)->assertOk()->assertJsonPath('data.hoan_tat_luc', $timestamp)
            ->assertJsonPath('data.phien_ban_ho_so', 2)->assertJsonPath('data.cho_phep_chinh_sua', false);
        $this->api('GET', self::PROFILE, [], $this->studentToken)->assertOk()->assertJsonPath('data.hoan_tat_luc', $timestamp);
    }

    public function test_completion_accepts_existing_inactive_choice_but_not_new_inactive_choice(): void
    {
        foreach ([1, 2] as $id) {
            DB::table('nganh_hoc')->insert(['id' => $id, 'ma_nganh' => 'OLD'.$id, 'ten_nganh' => 'Ngành cũ '.$id, 'trang_thai' => 'NGUNG_HOAT_DONG']);
        }
        $this->student->forceFill(['nganh_mong_muon_id' => 1])->save();
        $this->permission(true, 0)->assertOk();
        $this->complete([...$this->personal(), 'nganh_mong_muon_id' => 2], 1)->assertUnprocessable()->assertJsonValidationErrors('nganh_mong_muon_id');
        $this->complete([...$this->personal(), 'nganh_mong_muon_id' => 1], 1)->assertOk()->assertJsonPath('data.nganh_mong_muon_id', 1);
    }

    public function test_student_cannot_submit_ids_account_or_profile_control_fields(): void
    {
        $this->permission(true, 0)->assertOk();
        $before = $this->student->fresh()->getAttributes();
        $accountBefore = $this->student->nguoiDung->getAttributes();
        foreach (['id', 'hoc_sinh_id', 'nguoi_dung_id', 'nguoi_dung', 'email', 'password', 'password_confirmation', 'role', 'trang_thai', 'cho_phep_chinh_sua', 'hoan_tat_luc', 'phien_ban_ho_so'] as $field) {
            foreach ([null, 'arbitrary'] as $value) {
                $this->draft([$field => $value], 1)->assertUnprocessable()->assertJsonValidationErrors($field);
                $this->complete([...$this->personal(), $field => $value], 1)->assertUnprocessable()->assertJsonValidationErrors($field);
            }
        }
        $this->assertSame($before, $this->student->fresh()->getAttributes());
        $this->assertSame($accountBefore, $this->student->nguoiDung->fresh()->getAttributes());
    }

    public function test_stale_student_and_admin_writes_never_overwrite_newer_changes(): void
    {
        $this->permission(true, 0)->assertOk();
        $this->draft(['dia_chi' => 'First tab'], 1)->assertOk();
        $this->draft(['dia_chi' => 'Second tab'], 1)->assertConflict();
        $this->complete($this->personal(), 1)->assertConflict();
        $path = '/hoc-sinh/'.$this->student->id;
        $oldEmail = $this->student->nguoiDung->email;
        $this->api('PUT', $path, ['email' => 'stale@profile.test', 'dia_chi' => 'Stale Admin', 'phien_ban_hien_tai' => 1], $this->adminToken)->assertConflict();
        $this->permission(false, 1)->assertConflict();
        $this->assertSame('First tab', $this->student->fresh()->dia_chi);
        $this->assertSame($oldEmail, $this->student->nguoiDung->fresh()->email);
        $this->api('PUT', $path, ['dia_chi' => 'Fresh Admin', 'phien_ban_hien_tai' => 2], $this->adminToken)
            ->assertOk()->assertJsonPath('data.cho_phep_chinh_sua', true)->assertJsonPath('data.phien_ban_ho_so', 3);
        $this->draft(['dia_chi' => 'Older student'], 2)->assertConflict();
        $this->permission(false, 3)->assertOk();
        $this->permission(true, 4)->assertOk();
        $this->draft(['dia_chi' => 'Before lock and reopen'], 3)->assertConflict();
        $this->assertSame('Fresh Admin', $this->student->fresh()->dia_chi);
    }

    public function test_expected_version_is_required_and_must_match_the_server(): void
    {
        $this->permission(true, 0)->assertOk();
        foreach ([['PATCH', self::PROFILE, $this->studentToken, []], ['POST', self::PROFILE.'/hoan-tat', $this->studentToken, $this->personal()],
            ['PUT', '/hoc-sinh/'.$this->student->id, $this->adminToken, []],
            ['PATCH', '/hoc-sinh/'.$this->student->id.'/quyen-chinh-sua', $this->adminToken, ['cho_phep_chinh_sua' => false]]] as [$method, $path, $token, $data]) {
            $this->api($method, $path, $data, $token)->assertUnprocessable()->assertJsonValidationErrors('phien_ban_hien_tai');
            foreach ([-1, 1.5, 'invalid', null] as $version) {
                $this->api($method, $path, [...$data, 'phien_ban_hien_tai' => $version], $token)
                    ->assertUnprocessable()->assertJsonValidationErrors('phien_ban_hien_tai');
            }
            $this->api($method, $path, [...$data, 'phien_ban_hien_tai' => 999], $token)->assertConflict();
        }
    }

    public function test_study_validation_uses_merged_data_and_preserves_null_versus_zero(): void
    {
        $this->permission(true, 0)->assertOk();
        $this->draft(['diem_trung_binh' => 8], 1)->assertUnprocessable()->assertJsonValidationErrors(['diem_trung_binh', 'thoi_diem_khai_bao']);
        $this->draft(['diem_trung_binh' => 8, 'thang_diem_gpa' => 10, 'thoi_diem_khai_bao' => '2026-01-01', 'trinh_do_topik' => 0], 1)
            ->assertOk()->assertJsonPath('data.trinh_do_topik', 0)->assertJsonPath('data.diem_trung_binh', '8.00');
        $this->draft(['thang_diem_gpa' => 4], 2)->assertUnprocessable()->assertJsonValidationErrors('diem_trung_binh');
        $this->draft(['thoi_diem_khai_bao' => null], 2)->assertUnprocessable()->assertJsonValidationErrors('thoi_diem_khai_bao');
        $this->draft(['nam_tot_nghiep' => 2027], 2)->assertUnprocessable()->assertJsonValidationErrors('nam_tot_nghiep');
        $this->draft(['trinh_do_topik' => null], 2)->assertOk()->assertJsonPath('data.trinh_do_topik', null)
            ->assertJsonPath('data.diem_trung_binh', '8.00')->assertJsonPath('data.thang_diem_gpa', '10.00');
        $this->complete([...$this->personal(), 'thang_diem_gpa' => null], 3)->assertUnprocessable()->assertJsonValidationErrors('diem_trung_binh');
        $this->complete($this->personal(), 3)->assertOk()->assertJsonPath('data.trinh_do_topik', null);
    }

    public function test_drafts_validate_supplied_values_and_unique_cccd(): void
    {
        $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Other', 'cccd' => 'EXISTING']);
        $this->permission(true, 0)->assertOk();
        foreach (['cccd' => 'EXISTING', 'ngay_sinh' => '2999-01-01', 'gioi_tinh' => 'INVALID', 'so_dien_thoai' => str_repeat('0', 21),
            'trinh_do_topik' => 7, 'diem_trung_binh' => 8.123, 'thang_diem_gpa' => 0,
            'nam_tot_nghiep' => -1, 'thoi_diem_khai_bao' => 'not-date', 'khoang_trong_hoc_tap' => -1,
            'nganh_mong_muon_id' => 999] as $field => $value) {
            $this->draft([$field => $value], 1)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->draft(['cccd' => '000001'], 1)->assertOk()->assertJsonPath('data.cccd', '000001');
        $this->draft(['cccd' => '000001'], 2)->assertOk();
        $this->draft(['cccd' => null], 3)->assertOk()->assertJsonPath('data.cccd', null);
    }

    public function test_catalogs_expose_active_and_own_inactive_choices_and_prevent_new_inactive_selections(): void
    {
        foreach ([['systems', 'he_du_hoc', 'ma_he', 'ten_he', 'he_du_hoc_mong_muon_id'],
            ['industries', 'nganh_hoc', 'ma_nganh', 'ten_nganh', 'nganh_mong_muon_id'],
            ['regions', 'khu_vuc', 'ma_khu_vuc', 'ten_khu_vuc', 'khu_vuc_mong_muon_id']] as [$key, $table, $code, $name, $field]) {
            foreach ([1, 2, 3] as $id) {
                DB::table($table)->insert(['id' => $id, $code => 'CODE'.$id, $name => 'Name'.$id, 'trang_thai' => $id === 1 ? 'HOAT_DONG' : 'NGUNG_HOAT_DONG']);
            }
            $this->student->forceFill([$field => 2])->save();
        }
        $response = $this->api('GET', self::PROFILE.'/danh-muc', [], $this->studentToken)->assertOk();
        foreach (['systems' => ['ma_he', 'ten_he'], 'industries' => ['ma_nganh', 'ten_nganh'], 'regions' => ['ma_khu_vuc', 'ten_khu_vuc']] as $key => [$code, $name]) {
            $this->assertSame([1, 2], array_column($response->json('data.'.$key), 'id'));
            $this->assertSame(['id', $code, $name, 'trang_thai'], array_keys($response->json('data.'.$key.'.0')));
        }
        $this->permission(true, 0)->assertOk();
        $version = 1;
        foreach (array_keys(QuyTacHoSoHocSinh::DANH_MUC) as $field) {
            $this->draft([$field => 3], $version)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->draft([$field => 2], $version++)->assertOk();
            $this->draft([$field => 1], $version++)->assertOk();
            $this->draft([$field => 2], $version)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->draft([$field => null], $version++)->assertOk();
        }
        DB::table('he_du_hoc')->where('id', 1)->update(['trang_thai' => 'NGUNG_HOAT_DONG']);
        $this->draft(['he_du_hoc_mong_muon_id' => 1], $version)->assertUnprocessable();
    }

    public function test_admin_permission_validation_and_non_student_targets(): void
    {
        $path = '/hoc-sinh/'.$this->student->id.'/quyen-chinh-sua';
        $this->api('PATCH', $path, ['phien_ban_hien_tai' => 0], $this->adminToken)->assertUnprocessable()->assertJsonValidationErrors('cho_phep_chinh_sua');
        $this->api('PATCH', $path, ['phien_ban_hien_tai' => 0, 'cho_phep_chinh_sua' => 'yes'], $this->adminToken)->assertUnprocessable();
        foreach (['email', 'password', 'role', 'trang_thai', 'nguoi_dung_id', 'hoan_tat_luc', 'phien_ban_ho_so'] as $field) {
            $this->api('PATCH', $path, ['phien_ban_hien_tai' => 0, 'cho_phep_chinh_sua' => true, $field => null], $this->adminToken)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        foreach (['ADMIN', 'STAFF'] as $role) {
            $profile = $this->account($role)->hocSinh()->create(['ho_ten' => 'Not student']);
            $this->api('PATCH', '/hoc-sinh/'.$profile->id.'/quyen-chinh-sua', ['phien_ban_hien_tai' => 0, 'cho_phep_chinh_sua' => true], $this->adminToken)->assertNotFound();
        }
        foreach (['cho_phep_chinh_sua' => true, 'hoan_tat_luc' => '2026-01-01', 'phien_ban_ho_so' => 999] as $field => $value) {
            $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['phien_ban_hien_tai' => 0, $field => $value], $this->adminToken)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
    }

    public function test_account_lock_still_blocks_profile_read_and_write(): void
    {
        $this->permission(true, 0)->assertOk();
        $this->api('PATCH', '/hoc-sinh/'.$this->student->id.'/trang-thai', ['trang_thai' => 'BI_KHOA'], $this->adminToken)->assertOk();
        $this->api('GET', self::PROFILE, [], $this->studentToken)->assertUnauthorized();
        $this->api('GET', self::PROFILE.'/danh-muc', [], $this->studentToken)->assertUnauthorized();
        $this->draft(['dia_chi' => 'Not saved'], 1)->assertUnauthorized();
        $this->complete($this->personal(), 1)->assertUnauthorized();
    }

    public function test_complete_does_not_create_or_modify_study_files(): void
    {
        foreach (['2026_09_18_000005_create_nhan_vien_table.php', '2026_09_18_000007_create_truong_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php');
        TruongSqliteSchema::createCheckedTable('ho_so_du_hoc', '2026_09_18_000009_create_ho_so_du_hoc_table.php');
        $this->permission(true, 0)->assertOk();
        $this->complete($this->personal(), 1)->assertOk();
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'HS-PROFILE', 'hoc_sinh_id' => $this->student->id, 'ngay_bat_dau' => '2026-01-01']);
        $before = (array) DB::table('ho_so_du_hoc')->first();
        $this->permission(true, 2)->assertOk();
        $this->complete(['dia_chi' => 'Bổ sung'], 3)->assertOk();
        $this->assertDatabaseCount('ho_so_du_hoc', 1);
        $this->assertSame($before, (array) DB::table('ho_so_du_hoc')->first());
    }

    public function test_failed_completion_rolls_back_data_timestamp_permission_and_version(): void
    {
        $this->permission(true, 0)->assertOk();
        $before = $this->student->fresh()->getAttributes();
        HocSinh::saved(function () {
            throw new RuntimeException('After save failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->complete($this->personal(), 1);
            $this->fail('Expected completion failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('After save failure', $exception->getMessage());
        } finally {
            HocSinh::flushEventListeners();
        }
        $this->assertSame($before, $this->student->fresh()->getAttributes());
    }

    public function test_registration_and_admin_creation_default_to_locked_incomplete_profiles(): void
    {
        $payload = ['ho_ten' => 'New student', 'email' => 'register@profile.test', 'password' => 'HocSinh@123', 'password_confirmation' => 'HocSinh@123'];
        $this->api('POST', '/register', $payload)->assertCreated();
        $registered = NguoiDung::where('email', $payload['email'])->firstOrFail();
        $token = $this->api('POST', '/login', ['email' => $payload['email'], 'password' => $payload['password']])->assertOk()->json('data.token');
        $this->api('GET', self::PROFILE, [], $token)->assertOk()->assertJsonPath('data.cho_phep_chinh_sua', false)
            ->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 0);
        $this->api('POST', '/hoc-sinh', [...$payload, 'email' => 'admin-created@profile.test'], $this->adminToken)->assertCreated()
            ->assertJsonPath('data.cho_phep_chinh_sua', false)->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 0);
        $this->api('POST', '/hoc-sinh', $payload, $this->adminToken)->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->assertSame(1, HocSinh::where('nguoi_dung_id', $registered->id)->count());
    }

    public function test_new_migration_sets_defaults_for_existing_rows_without_changing_profile_data(): void
    {
        $migration = require database_path('migrations/2026_10_08_000001_add_profile_controls_to_hoc_sinh.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('hoc_sinh', 'cho_phep_chinh_sua'));
        $before = (array) DB::table('hoc_sinh')->first();
        $migration->up();
        $after = (array) DB::table('hoc_sinh')->first();
        $this->assertSame(0, $after['cho_phep_chinh_sua']);
        $this->assertNull($after['hoan_tat_luc']);
        $this->assertSame(0, $after['phien_ban_ho_so']);
        unset($after['cho_phep_chinh_sua'], $after['hoan_tat_luc'], $after['phien_ban_ho_so']);
        $this->assertSame($before, $after);
    }
}
