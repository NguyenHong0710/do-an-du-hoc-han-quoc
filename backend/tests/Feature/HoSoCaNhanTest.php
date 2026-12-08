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

    public function test_student_reads_and_edits_only_own_profile_despite_legacy_lock(): void
    {
        $other = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Người khác', 'cccd' => 'PRIVATE']);
        $response = $this->api('GET', self::PROFILE, [], $this->studentToken)->assertOk()
            ->assertJsonPath('data.id', $this->student->id)->assertJsonMissingPath('data.cho_phep_chinh_sua')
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
        $this->draft(['ho_ten' => 'Updated'], 0)->assertOk();
        $this->complete($this->personal(), 1)->assertOk();
        $this->assertSame('Người khác', $other->fresh()->ho_ten);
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
            $this->api('PATCH', $path, ['cho_phep_chinh_sua' => true, 'phien_ban_hien_tai' => 0], $token)->assertNotFound();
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

    public function test_legacy_permission_values_do_not_control_student_edits(): void
    {
        $accountBefore = $this->student->nguoiDung->getAttributes();
        foreach ([false, true] as $version => $legacyValue) {
            $this->student->forceFill(['cho_phep_chinh_sua' => $legacyValue])->save();
            $this->draft(['dia_chi' => 'Draft '.$version], $version)->assertOk();
            $this->assertSame($legacyValue, $this->student->fresh()->cho_phep_chinh_sua);
        }
        $this->api('GET', '/me', [], $this->studentToken)->assertOk();
        $this->assertSame($accountBefore, $this->student->nguoiDung->fresh()->getAttributes());
    }

    public function test_completion_requires_each_personal_field_and_validation_is_atomic(): void
    {
        $this->draft([], 0)->assertOk();
        foreach (QuyTacHoSoHocSinh::BAT_BUOC_HOAN_TAT as $field) {
            $data = array_replace($this->personal(), [$field => null, 'ghi_chu_nguyen_vong' => 'Must not be saved']);
            $this->complete($data, 1)->assertUnprocessable()->assertJsonValidationErrors($field);
            $this->assertNull($this->student->fresh()->ghi_chu_nguyen_vong);
            $this->assertNull($this->student->fresh()->hoan_tat_luc);
            $this->assertSame(1, $this->student->fresh()->phien_ban_ho_so);
            $this->assertFalse($this->student->fresh()->cho_phep_chinh_sua);
        }
    }

    public function test_completion_allows_immediate_further_edits_without_admin_approval(): void
    {
        $this->draft($this->personal(), 0)->assertOk();
        $timestamp = $this->complete(['dia_chi' => 'Final address'], 1)->assertOk()
            ->assertJsonPath('data.phien_ban_ho_so', 2)->json('data.hoan_tat_luc');
        $this->assertNotNull($timestamp);
        $this->draft(['dia_chi' => 'Updated after completion'], 2)->assertOk()
            ->assertJsonPath('data.hoan_tat_luc', $timestamp);
        $this->complete(['nguoi_lien_he' => 'New contact'], 3)->assertOk();
        $this->draft(['ho_ten' => 'Updated again'], 4)->assertOk();
        $this->assertFalse($this->student->fresh()->cho_phep_chinh_sua);
    }

    public function test_admin_email_only_and_noop_preserve_completion_and_personal_data(): void
    {
        $timestamp = $this->complete($this->personal(), 0)->assertOk()->json('data.hoan_tat_luc');
        $path = '/hoc-sinh/'.$this->student->id;
        $this->api('PUT', $path, ['email' => 'changed@profile.test', 'phien_ban_hien_tai' => 1], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', $timestamp)->assertJsonPath('data.phien_ban_ho_so', 2);
        $this->api('PUT', $path, ['phien_ban_hien_tai' => 2], $this->adminToken)
            ->assertOk()->assertJsonPath('data.phien_ban_ho_so', 2);
        $this->draft(['dia_chi' => 'Student update'], 2)->assertOk();
    }

    public function test_student_can_update_completed_profile_and_complete_missing_data_again(): void
    {
        $this->complete($this->personal(), 0)->assertOk();
        $version = 1;
        foreach (array_diff(QuyTacHoSoHocSinh::BAT_BUOC_HOAN_TAT, ['ho_ten']) as $field) {
            $this->draft([$field => null], $version++)->assertOk()->assertJsonPath('data.hoan_tat_luc', null);
            $this->complete([$field => $this->personal()[$field]], $version++)->assertOk();
            $this->assertNotNull($this->student->fresh()->hoan_tat_luc);
        }
        $this->draft(['ho_ten' => null], $version)->assertUnprocessable();
    }

    public function test_admin_cannot_update_any_student_declaration_even_with_email(): void
    {
        foreach ([false, true] as $completed) {
            if ($completed) $this->complete($this->personal(), 0)->assertOk();
            $before = $this->student->fresh()->getAttributes();
            $accountBefore = $this->student->nguoiDung->fresh()->getAttributes();
            foreach (array_keys(QuyTacHoSoHocSinh::rules()) as $field) {
                foreach ([null, $this->personal()[$field] ?? 'Changed'] as $value) {
                    $this->api('PUT', '/hoc-sinh/'.$this->student->id, [
                        $field => $value, 'email' => 'not-saved@profile.test', 'phien_ban_hien_tai' => (int) $completed,
                    ], $this->adminToken)->assertUnprocessable()->assertJsonValidationErrors($field);
                    $this->assertSame($before, $this->student->fresh()->getAttributes());
                    $this->assertSame($accountBefore, $this->student->nguoiDung->fresh()->getAttributes());
                }
            }
        }
    }

    public function test_email_only_does_not_complete_a_student_draft(): void
    {
        $this->draft($this->personal(), 0)->assertOk();
        $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['email' => 'email-only@profile.test', 'phien_ban_hien_tai' => 1], $this->adminToken)
            ->assertOk()->assertJsonPath('data.hoan_tat_luc', null);
        $this->complete([], 2)->assertOk();
    }

    public function test_student_invalid_values_are_rejected_without_changing_completion_data_or_version(): void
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
                $this->draft([...$this->personal(), ...$invalid], $version)
                    ->assertUnprocessable();
                $this->assertSame($before, $this->student->fresh()->getAttributes());
            }
            if ($version === 0) {
                $this->complete($this->personal(), 0)->assertOk();
            }
        }
    }

    public function test_student_must_correct_invalid_legacy_data_before_completion(): void
    {
        $this->student->forceFill([...$this->personal(), 'ngay_sinh' => '2999-01-01'])->save();
        $this->complete([], 0)->assertUnprocessable()->assertJsonValidationErrors('ngay_sinh');
        $this->complete(['ngay_sinh' => $this->personal()['ngay_sinh']], 0)->assertOk();
    }

    public function test_removed_permission_endpoint_cannot_mutate_data_or_completion(): void
    {
        $this->complete($this->personal(), 0)->assertOk();
        $before = $this->student->fresh()->getAttributes();
        foreach ([null, $this->adminToken, $this->studentToken, app('tymon.jwt')->fromUser($this->account('STAFF'))] as $token) {
            foreach ([false, true] as $allow) {
                $this->api('PATCH', '/hoc-sinh/'.$this->student->id.'/quyen-chinh-sua', [
                    'cho_phep_chinh_sua' => $allow, 'phien_ban_hien_tai' => 1,
                ], $token)->assertNotFound();
            }
        }
        $this->assertSame($before, $this->student->fresh()->getAttributes());
        $this->draft(['dia_chi' => 'Still editable'], 1)->assertOk();
    }

    public function test_completion_accepts_existing_inactive_choice_but_not_new_inactive_choice(): void
    {
        foreach ([1, 2] as $id) {
            DB::table('nganh_hoc')->insert(['id' => $id, 'ma_nganh' => 'OLD'.$id, 'ten_nganh' => 'Ngành cũ '.$id, 'trang_thai' => 'NGUNG_HOAT_DONG']);
        }
        $this->student->forceFill(['nganh_mong_muon_id' => 1])->save();
        $this->draft([], 0)->assertOk();
        $this->complete([...$this->personal(), 'nganh_mong_muon_id' => 2], 1)->assertUnprocessable()->assertJsonValidationErrors('nganh_mong_muon_id');
        $this->complete([...$this->personal(), 'nganh_mong_muon_id' => 1], 1)->assertOk()->assertJsonPath('data.nganh_mong_muon_id', 1);
    }

    public function test_student_cannot_submit_ids_account_or_profile_control_fields(): void
    {
        $this->draft([], 0)->assertOk();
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

    public function test_stale_student_and_admin_account_writes_never_overwrite_newer_changes(): void
    {
        $this->draft(['dia_chi' => 'First tab'], 0)->assertOk();
        $this->draft(['dia_chi' => 'Second tab'], 0)->assertConflict();
        $this->complete($this->personal(), 0)->assertConflict();
        $path = '/hoc-sinh/'.$this->student->id;
        $oldEmail = $this->student->nguoiDung->email;
        $this->api('PUT', $path, ['email' => 'stale@profile.test', 'phien_ban_hien_tai' => 0], $this->adminToken)->assertConflict();
        $this->assertSame('First tab', $this->student->fresh()->dia_chi);
        $this->assertSame($oldEmail, $this->student->nguoiDung->fresh()->email);
        $this->api('PUT', $path, ['email' => 'fresh@profile.test', 'phien_ban_hien_tai' => 1], $this->adminToken)->assertOk();
        $this->draft(['dia_chi' => 'Older student'], 1)->assertConflict();
        $this->draft(['dia_chi' => 'Refreshed student'], 2)->assertOk();
    }

    public function test_expected_version_is_required_and_must_match_the_server(): void
    {
        $this->draft([], 0)->assertOk();
        foreach ([['PATCH', self::PROFILE, $this->studentToken, []], ['POST', self::PROFILE.'/hoan-tat', $this->studentToken, $this->personal()],
            ['PUT', '/hoc-sinh/'.$this->student->id, $this->adminToken, []]] as [$method, $path, $token, $data]) {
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
        $this->draft([], 0)->assertOk();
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
        $this->draft([], 0)->assertOk();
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
        $this->draft([], 0)->assertOk();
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

    public function test_admin_cannot_submit_legacy_profile_controls_through_account_api(): void
    {
        $before = $this->student->fresh()->getAttributes();
        foreach (['cho_phep_chinh_sua' => true, 'hoan_tat_luc' => '2026-01-01', 'phien_ban_ho_so' => 999] as $field => $value) {
            $this->api('PUT', '/hoc-sinh/'.$this->student->id, ['phien_ban_hien_tai' => 0, $field => $value], $this->adminToken)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertSame($before, $this->student->fresh()->getAttributes());
    }

    public function test_account_lock_still_blocks_profile_read_and_write(): void
    {
        $this->draft([], 0)->assertOk();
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
        $this->draft([], 0)->assertOk();
        $this->complete($this->personal(), 1)->assertOk();
        $this->assertDatabaseCount('ho_so_du_hoc', 0);
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'HS-PROFILE', 'hoc_sinh_id' => $this->student->id, 'ngay_bat_dau' => '2026-01-01']);
        $before = (array) DB::table('ho_so_du_hoc')->first();
        $this->draft(['dia_chi' => 'Draft after completion'], 2)->assertOk();
        $this->complete(['dia_chi' => 'Bổ sung'], 3)->assertOk();
        $this->assertDatabaseCount('ho_so_du_hoc', 1);
        $this->assertSame($before, (array) DB::table('ho_so_du_hoc')->first());
    }

    public function test_failed_completion_rolls_back_data_timestamp_permission_and_version(): void
    {
        $this->draft([], 0)->assertOk();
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

    public function test_registration_and_admin_creation_allow_immediate_student_edits(): void
    {
        $payload = ['ho_ten' => 'New student', 'email' => 'register@profile.test', 'password' => 'HocSinh@123', 'password_confirmation' => 'HocSinh@123'];
        $this->api('POST', '/register', $payload)->assertCreated();
        $registered = NguoiDung::where('email', $payload['email'])->firstOrFail();
        $token = $this->api('POST', '/login', ['email' => $payload['email'], 'password' => $payload['password']])->assertOk()->json('data.token');
        $this->api('GET', self::PROFILE, [], $token)->assertOk()->assertJsonMissingPath('data.cho_phep_chinh_sua')
            ->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 0);
        $this->api('POST', '/hoc-sinh', [...$payload, 'email' => 'admin-created@profile.test'], $this->adminToken)->assertCreated()
            ->assertJsonMissingPath('data.cho_phep_chinh_sua')->assertJsonPath('data.hoan_tat_luc', null)->assertJsonPath('data.phien_ban_ho_so', 0);
        $this->api('PATCH', self::PROFILE, ['dia_chi' => 'New student update', 'phien_ban_hien_tai' => 0], $token)->assertOk();
        $created = NguoiDung::where('email', 'admin-created@profile.test')->firstOrFail();
        $createdToken = app('tymon.jwt')->fromUser($created);
        $this->api('PATCH', self::PROFILE, ['dia_chi' => 'Created by admin', 'phien_ban_hien_tai' => 0], $createdToken)->assertOk();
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
