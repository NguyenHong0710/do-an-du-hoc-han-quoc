<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use App\Models\NhanVien;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class AdminNhanVienTest extends TestCase
{
    private const URL = '/api/admin/nhan-vien';

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000005_create_nhan_vien_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
    }

    private function account(string $role = 'ADMIN'): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill([
            'email' => 'account'.(NguoiDung::count() + 1).'@duhoc.test',
            'password' => 'MatKhauTest@123',
            'role' => $role,
            'trang_thai' => 'HOAT_DONG',
        ])->save();

        return $account;
    }

    private function staff(array $attributes = [], string $role = 'STAFF'): NhanVien
    {
        return $this->account($role)->nhanVien()->create(array_replace([
            'ho_ten' => 'Nguyễn Văn An',
            'ma_nhan_vien' => 'NV'.(NhanVien::count() + 1),
        ], $attributes))->refresh()->load('nguoiDung');
    }

    private function payload(array $attributes = []): array
    {
        return array_replace([
            'email' => 'nhanvien@duhoc.test',
            'password' => 'NhanVien@123',
            'password_confirmation' => 'NhanVien@123',
            'ho_ten' => 'Trần Thị Lan',
            'ma_nhan_vien' => 'NV-MOI',
        ], $attributes);
    }

    private function callApi(string $method, string $uri, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, $uri, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function adminToken(): string
    {
        return app('tymon.jwt')->fromUser($this->account());
    }

    private function assertNoSecrets(mixed $data): void
    {
        if (! is_array($data)) {
            return;
        }
        foreach ($data as $key => $value) {
            $this->assertNotContains($key, ['password', 'token', 'tokens', 'remember_token']);
            $this->assertNoSecrets($value);
        }
    }

    public static function deniedRoles(): array
    {
        return ['guest' => [null, 401], 'staff' => ['STAFF', 403], 'student' => ['STUDENT', 403]];
    }

    #[DataProvider('deniedRoles')]
    public function test_all_five_routes_require_admin(?string $role, int $status): void
    {
        $token = $role ? app('tymon.jwt')->fromUser($this->account($role)) : null;
        foreach ([['GET', ''], ['POST', ''], ['GET', '/999'], ['PUT', '/999'], ['PATCH', '/999/trang-thai']] as [$method, $suffix]) {
            $this->callApi($method, self::URL.$suffix, [], $token)->assertStatus($status)
                ->assertJsonPath('success', false)->assertJsonPath('errors', null);
        }
        $this->assertDatabaseCount('nhan_vien', 0);
    }

    public function test_admin_lists_searches_filters_and_paginates_staff(): void
    {
        $token = $this->adminToken();
        $first = $this->staff(['ho_ten' => 'Lan', 'trang_thai' => 'NGHI_LAM']);
        $first->nguoiDung->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $second = $this->staff(['ho_ten' => 'An']);
        $this->staff(['ho_ten' => 'Lan admin'], 'ADMIN');
        $response = $this->callApi('GET', self::URL.'?per_page=1', [], $token);
        $response->assertOk()->assertJsonPath('data.pagination.total', 2)
            ->assertJsonPath('data.pagination.last_page', 2)->assertJsonPath('data.items.0.id', $second->id);
        $this->assertNoSecrets($response->json());
        $this->callApi('GET', self::URL.'?search=Lan&trang_thai=NGHI_LAM&trang_thai_tai_khoan=BI_KHOA', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $first->id);
        $this->callApi('GET', self::URL.'?search='.urlencode($second->nguoiDung->email), [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $second->id);
        $this->callApi('GET', self::URL.'?search='.urlencode($second->ma_nhan_vien), [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $second->id);
        $this->callApi('GET', self::URL.'?per_page=1&page=2', [], $token)->assertOk()->assertJsonPath('data.items.0.id', $first->id);
        $this->callApi('GET', self::URL.'?search=%25', [], $token)->assertOk()->assertJsonPath('data.pagination.total', 0);
    }

    public function test_create_saves_both_records_with_fixed_staff_role_hashed_password_and_defaults(): void
    {
        $token = $this->adminToken();
        $response = $this->callApi('POST', self::URL, $this->payload(['email' => ' NHANVIEN@DUHOC.TEST ']), $token);
        $response->assertCreated()->assertJsonPath('success', true)->assertJsonPath('data.nguoi_dung.role', 'STAFF')
            ->assertJsonPath('data.nguoi_dung.email', 'nhanvien@duhoc.test')
            ->assertJsonPath('data.nguoi_dung.trang_thai', 'HOAT_DONG')->assertJsonPath('data.trang_thai', 'DANG_LAM');
        $this->assertNoSecrets($response->json());
        $this->assertDatabaseCount('nguoi_dung', 2);
        $this->assertDatabaseCount('nhan_vien', 1);
        $nhanVien = NhanVien::findOrFail($response->json('data.id'));
        $this->assertSame($nhanVien->nguoi_dung_id, $response->json('data.nguoi_dung.id'));
        $this->assertTrue(Hash::check('NhanVien@123', $nhanVien->nguoiDung->password));
        $this->assertNotSame('NhanVien@123', $nhanVien->nguoiDung->password);
    }

    public function test_create_rejects_duplicate_email_or_employee_code_without_orphan_account(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $this->callApi('POST', self::URL, $this->payload(['email' => strtoupper($staff->nguoiDung->email)]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->callApi('POST', self::URL, $this->payload(['ma_nhan_vien' => $staff->ma_nhan_vien]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('ma_nhan_vien');
        $this->assertDatabaseCount('nguoi_dung', 2);
        $this->assertDatabaseCount('nhan_vien', 1);
    }

    public function test_create_requires_matching_password_confirmation(): void
    {
        $token = $this->adminToken();
        $missing = $this->payload();
        unset($missing['password_confirmation']);
        $this->callApi('POST', self::URL, $missing, $token)->assertUnprocessable()
            ->assertJsonValidationErrors(['password', 'password_confirmation']);
        $this->callApi('POST', self::URL, $this->payload(['password_confirmation' => 'Different@123']), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('nguoi_dung', 1);
        $this->assertDatabaseCount('nhan_vien', 0);
    }

    public function test_working_status_changes_keep_account_status_and_password(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $hash = $staff->nguoiDung->password;
        foreach (['HOAT_DONG', 'BI_KHOA'] as $accountStatus) {
            $staff->nguoiDung->forceFill(['trang_thai' => $accountStatus])->save();
            foreach (['NGHI_LAM', 'DANG_LAM'] as $status) {
                $this->callApi('PUT', self::URL.'/'.$staff->id, ['trang_thai' => $status], $token)
                    ->assertOk()->assertJsonPath('data.trang_thai', $status)
                    ->assertJsonPath('data.nguoi_dung.trang_thai', $accountStatus);
                $this->assertSame($hash, $staff->nguoiDung->fresh()->password);
            }
        }
    }

    public function test_delete_is_not_available_and_keeps_both_records(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $this->callApi('DELETE', self::URL.'/'.$staff->id, [], $token)->assertStatus(405);
        $this->assertDatabaseHas('nhan_vien', ['id' => $staff->id]);
        $this->assertDatabaseHas('nguoi_dung', ['id' => $staff->nguoi_dung_id]);
    }

    public function test_validation_rejects_missing_invalid_or_oversized_fields(): void
    {
        $token = $this->adminToken();
        $this->callApi('POST', self::URL, [], $token)->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password', 'ho_ten', 'ma_nhan_vien']);
        $this->callApi('POST', self::URL, $this->payload([
            'email' => 'invalid', 'password' => 'short', 'password_confirmation' => 'short', 'ho_ten' => str_repeat('a', 256),
            'ma_nhan_vien' => str_repeat('a', 31), 'so_dien_thoai' => str_repeat('1', 21),
            'ngay_vao_lam' => '2026-02-30', 'trang_thai' => 'HOAT_DONG', 'ghi_chu' => str_repeat('a', 16001),
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors([
            'email', 'password', 'ho_ten', 'ma_nhan_vien', 'so_dien_thoai', 'ngay_vao_lam', 'trang_thai', 'ghi_chu',
        ]);
        $this->callApi('POST', self::URL, $this->payload(['password' => str_repeat('á', 40).'1', 'password_confirmation' => str_repeat('á', 40).'1']), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->callApi('GET', self::URL.'?per_page=101&page=0&trang_thai=BI_KHOA', [], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['per_page', 'page', 'trang_thai']);
        $this->assertDatabaseCount('nguoi_dung', 1);
        $this->assertDatabaseCount('nhan_vien', 0);
    }

    public function test_role_and_account_link_cannot_be_injected_on_create_or_update(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        foreach (['ADMIN', 'STUDENT'] as $role) {
            $this->callApi('POST', self::URL, $this->payload(['role' => $role]), $token)
                ->assertUnprocessable()->assertJsonValidationErrors('role');
            $this->callApi('PUT', self::URL.'/'.$staff->id, ['role' => $role, 'nguoi_dung_id' => 1], $token)
                ->assertUnprocessable()->assertJsonValidationErrors(['role', 'nguoi_dung_id']);
        }
        $this->assertSame('STAFF', $staff->nguoiDung->fresh()->role);
        $this->assertDatabaseCount('nguoi_dung', 2);
    }

    public function test_show_returns_safe_details_and_unknown_ids_return_consistent_404(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff(['ngay_vao_lam' => '2026-09-19', 'so_dien_thoai' => '+84901234567']);
        $response = $this->callApi('GET', self::URL.'/'.$staff->id, [], $token);
        $response->assertOk()->assertJsonPath('data.ngay_vao_lam', '2026-09-19')
            ->assertJsonPath('data.nguoi_dung.email', $staff->nguoiDung->email);
        $this->assertNoSecrets($response->json());
        foreach (['GET', 'PUT', 'PATCH'] as $method) {
            $suffix = $method === 'PATCH' ? '/trang-thai' : '';
            $this->callApi($method, self::URL.'/999'.$suffix, $method === 'PATCH' ? ['trang_thai' => 'BI_KHOA'] : [], $token)
                ->assertNotFound()->assertExactJson([
                    'success' => false, 'message' => 'Không tìm thấy dữ liệu yêu cầu.', 'errors' => null,
                ]);
        }
    }

    public function test_update_changes_both_records_and_accepts_unchanged_unique_values(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $this->callApi('PUT', self::URL.'/'.$staff->id, [
            'email' => $staff->nguoiDung->email, 'ma_nhan_vien' => $staff->ma_nhan_vien,
        ], $token)->assertOk();
        $response = $this->callApi('PUT', self::URL.'/'.$staff->id, [
            'email' => ' UPDATED@DUHOC.TEST ', 'ho_ten' => 'Tên mới', 'ma_nhan_vien' => 'NV-UPDATED',
            'so_dien_thoai' => '0901234567', 'ngay_vao_lam' => '2026-09-01',
            'trang_thai' => 'NGHI_LAM', 'ghi_chu' => 'Nghỉ làm, giữ hồ sơ cũ.',
        ], $token);
        $response->assertOk()->assertJsonPath('data.nguoi_dung.email', 'updated@duhoc.test')
            ->assertJsonPath('data.ho_ten', 'Tên mới')->assertJsonPath('data.trang_thai', 'NGHI_LAM')
            ->assertJsonPath('data.nguoi_dung.trang_thai', 'HOAT_DONG');
        $this->assertNoSecrets($response->json());
        $this->callApi('PUT', self::URL.'/'.$staff->id, [
            'so_dien_thoai' => null, 'ngay_vao_lam' => null, 'ghi_chu' => null,
        ], $token)->assertOk()->assertJsonPath('data.so_dien_thoai', null)->assertJsonPath('data.ngay_vao_lam', null);
    }

    public function test_update_rejects_email_and_code_used_by_other_records(): void
    {
        $token = $this->adminToken();
        $first = $this->staff();
        $second = $this->staff();
        $this->callApi('PUT', self::URL.'/'.$first->id, [
            'email' => $second->nguoiDung->email, 'ma_nhan_vien' => $second->ma_nhan_vien,
        ], $token)->assertUnprocessable()->assertJsonValidationErrors(['email', 'ma_nhan_vien']);
        $this->assertSame($first->nguoiDung->email, $first->nguoiDung->fresh()->email);
        $this->assertSame($first->ma_nhan_vien, $first->fresh()->ma_nhan_vien);
    }

    public static function emptyPasswords(): array
    {
        return ['omitted' => [[]], 'null' => [['password' => null]], 'empty' => [['password' => '']]];
    }

    #[DataProvider('emptyPasswords')]
    public function test_empty_password_does_not_replace_existing_hash(array $input): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $hash = $staff->nguoiDung->password;
        $this->callApi('PUT', self::URL.'/'.$staff->id, $input, $token)->assertOk();
        $this->assertSame($hash, $staff->nguoiDung->fresh()->password);
    }

    public function test_new_password_is_validated_hashed_and_can_login(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $this->callApi('PUT', self::URL.'/'.$staff->id, ['password' => 'bad'], $token)->assertUnprocessable();
        $response = $this->callApi('PUT', self::URL.'/'.$staff->id, ['password' => 'MatKhauMoi@123'], $token);
        $response->assertOk();
        $this->assertNoSecrets($response->json());
        $this->assertTrue(Hash::check('MatKhauMoi@123', $staff->nguoiDung->fresh()->password));
        $this->callApi('POST', '/api/login', ['email' => $staff->nguoiDung->email, 'password' => 'MatKhauMoi@123'])->assertOk();
        $this->callApi('POST', '/api/login', ['email' => $staff->nguoiDung->email, 'password' => 'MatKhauTest@123'])->assertUnauthorized();
    }

    public function test_lock_revokes_all_staff_tokens_and_unlock_does_not_restore_them(): void
    {
        $adminToken = $this->adminToken();
        $staff = $this->staff();
        $first = app('tymon.jwt')->fromUser($staff->nguoiDung);
        $second = app('tymon.jwt')->fromUser($staff->nguoiDung);
        $other = app('tymon.jwt')->fromUser($this->staff()->nguoiDung);
        $this->callApi('PATCH', self::URL.'/'.$staff->id.'/trang-thai', ['trang_thai' => 'BI_KHOA'], $adminToken)
            ->assertOk()->assertJsonPath('data.nguoi_dung.trang_thai', 'BI_KHOA')->assertJsonPath('data.trang_thai', 'DANG_LAM');
        $this->callApi('GET', '/api/me', [], $adminToken)->assertOk();
        $this->callApi('GET', '/api/me', [], $other)->assertOk();
        $this->callApi('POST', '/api/login', ['email' => $staff->nguoiDung->email, 'password' => 'MatKhauTest@123'])->assertForbidden();
        $this->callApi('GET', '/api/me', [], $first)->assertUnauthorized();
        $this->callApi('GET', '/api/me', [], $second)->assertUnauthorized();
        $this->callApi('PATCH', self::URL.'/'.$staff->id.'/trang-thai', ['trang_thai' => 'HOAT_DONG'], $adminToken)
            ->assertOk()->assertJsonPath('data.nguoi_dung.trang_thai', 'HOAT_DONG');
        $this->callApi('GET', '/api/me', [], $first)->assertUnauthorized();
        $this->callApi('GET', '/api/me', [], $second)->assertUnauthorized();
        $newToken = $this->callApi('POST', '/api/login', ['email' => $staff->nguoiDung->email, 'password' => 'MatKhauTest@123'])
            ->assertOk()->json('data.token');
        $this->callApi('GET', '/api/me', [], $newToken)->assertOk()->assertJsonPath('data.nguoi_dung.id', $staff->nguoi_dung_id);
    }

    public function test_status_endpoint_validates_account_enum_and_rejects_role_changes(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $this->callApi('PATCH', self::URL.'/'.$staff->id.'/trang-thai', ['trang_thai' => 'NGHI_LAM'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('trang_thai');
        $this->callApi('PATCH', self::URL.'/'.$staff->id.'/trang-thai', ['trang_thai' => 'BI_KHOA', 'role' => 'ADMIN'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('role');
        $this->assertSame('HOAT_DONG', $staff->nguoiDung->fresh()->trang_thai);
    }

    public function test_admin_or_student_accounts_cannot_be_managed_as_staff(): void
    {
        $token = $this->adminToken();
        foreach (['ADMIN', 'STUDENT'] as $role) {
            $profile = $this->staff([], $role);
            $this->callApi('GET', self::URL.'/'.$profile->id, [], $token)->assertNotFound();
            $this->callApi('PUT', self::URL.'/'.$profile->id, ['email' => 'changed@duhoc.test'], $token)->assertNotFound();
            $this->callApi('PATCH', self::URL.'/'.$profile->id.'/trang-thai', ['trang_thai' => 'BI_KHOA'], $token)->assertNotFound();
            $this->assertSame($role, $profile->nguoiDung->fresh()->role);
            $this->assertSame('HOAT_DONG', $profile->nguoiDung->fresh()->trang_thai);
        }
    }

    public function test_employee_insert_failure_rolls_back_the_created_account(): void
    {
        $token = $this->adminToken();
        NhanVien::creating(function () {
            throw new RuntimeException('Simulated employee insert failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->callApi('POST', self::URL, $this->payload(), $token);
            $this->fail('Expected employee insert to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated employee insert failure', $exception->getMessage());
        } finally {
            NhanVien::flushEventListeners();
        }
        $this->assertDatabaseCount('nguoi_dung', 1);
        $this->assertDatabaseCount('nhan_vien', 0);
    }

    public function test_employee_update_failure_rolls_back_account_email_and_password(): void
    {
        $token = $this->adminToken();
        $staff = $this->staff();
        $hash = $staff->nguoiDung->password;
        $staffToken = app('tymon.jwt')->fromUser($staff->nguoiDung);
        $session = \App\Support\PhienJwt::hienTai($staff->nguoi_dung_id);
        NhanVien::updating(function () {
            throw new RuntimeException('Simulated employee update failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->callApi('PUT', self::URL.'/'.$staff->id, [
                'email' => 'rollback@duhoc.test', 'password' => 'Rollback@123', 'ho_ten' => 'Changed',
            ], $token);
            $this->fail('Expected employee update to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated employee update failure', $exception->getMessage());
        } finally {
            NhanVien::flushEventListeners();
        }
        $this->assertSame($staff->nguoiDung->email, $staff->nguoiDung->fresh()->email);
        $this->assertSame($hash, $staff->nguoiDung->fresh()->password);
        $this->assertSame($staff->ho_ten, $staff->fresh()->ho_ten);
        $this->assertSame($session, \App\Support\PhienJwt::hienTai($staff->nguoi_dung_id));
        $this->callApi('GET', '/api/me', [], $staffToken)->assertOk();
    }

    public function test_password_reset_revokes_all_old_staff_sessions_only_after_valid_save(): void
    {
        $admin=$this->adminToken();$staff=$this->staff();
        $tokens=[app('tymon.jwt')->fromUser($staff->nguoiDung),app('tymon.jwt')->fromUser($staff->nguoiDung)];
        $other=app('tymon.jwt')->fromUser($this->staff()->nguoiDung);
        $this->callApi('PUT',self::URL.'/'.$staff->id,['password'=>'bad'],$admin)->assertUnprocessable();
        foreach($tokens as $token)$this->callApi('GET','/api/me',[],$token)->assertOk();
        foreach([[],['password'=>null],['password'=>''],['ghi_chu'=>'Chỉ cập nhật ghi chú']] as $input) {
            $this->callApi('PUT',self::URL.'/'.$staff->id,$input,$admin)->assertOk();
            foreach($tokens as $token)$this->callApi('GET','/api/me',[],$token)->assertOk();
        }
        $this->callApi('PUT',self::URL.'/'.$staff->id,['password'=>'MatKhauMoi@123'],$admin)->assertOk();
        foreach($tokens as $token)$this->callApi('GET','/api/me',[],$token)->assertUnauthorized();
        foreach([$admin,$other] as $token)$this->callApi('GET','/api/me',[],$token)->assertOk();
        $this->assertTrue(Hash::check('MatKhauMoi@123',$staff->nguoiDung->fresh()->password));
        $this->callApi('POST','/api/login',['email'=>$staff->nguoiDung->email,'password'=>'MatKhauTest@123'])->assertUnauthorized();
        $new=$this->callApi('POST','/api/login',['email'=>$staff->nguoiDung->email,'password'=>'MatKhauMoi@123'])->assertOk()->json('data.token');
        $this->callApi('GET','/api/me',[],$new)->assertOk()->assertJsonPath('data.nguoi_dung.id',$staff->nguoi_dung_id);
        foreach($tokens as $token)$this->callApi('GET','/api/me',[],$token)->assertUnauthorized();
    }

    public static function revocationFailures(): array { return ['false'=>[false],'exception'=>[true]]; }

    #[DataProvider('revocationFailures')]
    public function test_revocation_failure_rolls_back_password_and_employee_changes(bool $throws): void
    {
        $admin=$this->adminToken();$staff=$this->staff();$old=app('tymon.jwt')->fromUser($staff->nguoiDung);
        $hash=$staff->nguoiDung->password;$version=\App\Support\PhienJwt::hienTai($staff->nguoi_dung_id);
        $store=\Illuminate\Support\Facades\Cache::store(config('jwt.cache_store'));
        $mock=\Mockery::mock($store)->makePartial();
        $failure=$mock->shouldReceive('forever')->once()->with('jwt:phien:'.$staff->nguoi_dung_id,\Mockery::type('string'));
        if($throws)$failure->andThrow(new RuntimeException('Simulated session cache failure'));else $failure->andReturn(false);
        \Illuminate\Support\Facades\Cache::shouldReceive('store')->with(config('jwt.cache_store'))->andReturn($mock);
        $this->withoutExceptionHandling();
        try {
            $this->callApi('PUT',self::URL.'/'.$staff->id,['password'=>'MatKhauMoi@123','ho_ten'=>'Tên mới'],$admin);
            $this->fail('Reset must fail when session revocation fails.');
        } catch(RuntimeException $e) {
            $this->assertSame($throws?'Simulated session cache failure':'Không thể thu hồi phiên đăng nhập.',$e->getMessage());
        }
        $this->assertSame($hash,$staff->nguoiDung->fresh()->password);
        $this->assertSame($staff->ho_ten,$staff->fresh()->ho_ten);
        $this->assertSame($version,\App\Support\PhienJwt::hienTai($staff->nguoi_dung_id));
        $this->callApi('GET','/api/me',[],$old)->assertOk();
    }
}
