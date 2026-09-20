<?php

namespace Tests\Feature;

use App\Models\HocSinh;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php',
            '2026_09_19_000004_create_personal_access_tokens_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        HocSinhSqliteSchema::create();
    }

    private function payload(array $overrides = []): array
    {
        return array_replace([
            'ho_ten' => 'Nguyễn Minh Anh', 'email' => 'student@example.test', 'so_dien_thoai' => '0912345678',
            'password' => 'HocSinh@123', 'password_confirmation' => 'HocSinh@123',
        ], $overrides);
    }

    public function test_registration_creates_linked_student_with_hash_without_logging_in(): void
    {
        $this->postJson('/api/register', $this->payload(['email' => ' STUDENT@EXAMPLE.TEST ']))
            ->assertCreated()->assertExactJson([
                'success' => true,
                'message' => 'Đăng ký thành công. Vui lòng đăng nhập bằng tài khoản vừa tạo.',
                'data' => null,
            ])->assertHeader('Cache-Control', 'no-store, private');

        $account = NguoiDung::sole();
        $this->assertSame('student@example.test', $account->email);
        $this->assertSame('STUDENT', $account->role);
        $this->assertSame('HOAT_DONG', $account->trang_thai);
        $this->assertTrue(Hash::check('HocSinh@123', $account->password));
        $this->assertDatabaseCount('hoc_sinh', 1);
        $this->assertDatabaseHas('hoc_sinh', [
            'nguoi_dung_id' => $account->id, 'ho_ten' => 'Nguyễn Minh Anh', 'so_dien_thoai' => '0912345678',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
        $this->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/login', ['email' => $account->email, 'password' => 'HocSinh@123'])
            ->assertOk()->assertJsonPath('data.nguoi_dung.role', 'STUDENT');
    }

    public function test_duplicate_email_is_rejected_without_extra_records(): void
    {
        $this->postJson('/api/register', $this->payload())->assertCreated();
        $this->postJson('/api/register', $this->payload(['email' => ' STUDENT@EXAMPLE.TEST ']))
            ->assertUnprocessable()->assertJsonPath('success', false)->assertJsonValidationErrors('email');
        $this->assertDatabaseCount('nguoi_dung', 1);
        $this->assertDatabaseCount('hoc_sinh', 1);
    }

    public function test_mismatched_password_confirmation_is_rejected(): void
    {
        $this->postJson('/api/register', $this->payload(['password_confirmation' => 'Other@123']))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('nguoi_dung', 0);
        $this->assertDatabaseCount('hoc_sinh', 0);
    }

    public function test_client_cannot_choose_role_or_account_status(): void
    {
        foreach (['ADMIN', 'STAFF'] as $role) {
            $this->postJson('/api/register', $this->payload(['role' => $role]))
                ->assertUnprocessable()->assertJsonValidationErrors('role');
        }
        $this->postJson('/api/register', $this->payload(['trang_thai' => 'BI_KHOA', 'nguoi_dung_id' => 42]))
            ->assertUnprocessable()->assertJsonValidationErrors(['trang_thai', 'nguoi_dung_id']);
        $this->assertDatabaseCount('nguoi_dung', 0);
        $this->assertDatabaseCount('hoc_sinh', 0);
    }

    public function test_registration_validates_required_fields_password_and_phone_schema(): void
    {
        $this->postJson('/api/register', [])->assertUnprocessable()
            ->assertJsonValidationErrors(['ho_ten', 'email', 'password', 'password_confirmation']);
        $this->postJson('/api/register', $this->payload([
            'email' => 'invalid', 'ho_ten' => ' ', 'so_dien_thoai' => str_repeat('1', 21),
            'password' => 'short', 'password_confirmation' => 'short',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['email', 'ho_ten', 'so_dien_thoai', 'password']);
        $password = str_repeat('a', 72).'1';
        $this->postJson('/api/register', $this->payload(['password' => $password, 'password_confirmation' => $password]))
            ->assertUnprocessable()->assertJsonValidationErrors('password');
        $this->assertDatabaseCount('nguoi_dung', 0);
        $this->postJson('/api/register', $this->payload(['so_dien_thoai' => null]))->assertCreated();
    }

    public function test_student_creation_failure_rolls_back_account(): void
    {
        HocSinh::creating(function () {
            throw new RuntimeException('Simulated student creation failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->postJson('/api/register', $this->payload());
            $this->fail('Expected the student insert to fail.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated student creation failure', $exception->getMessage());
        } finally {
            HocSinh::flushEventListeners();
        }
        $this->assertDatabaseCount('nguoi_dung', 0);
        $this->assertDatabaseCount('hoc_sinh', 0);
    }

    public function test_registration_has_its_own_rate_limit_response(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/register', [])->assertUnprocessable();
        }
        $this->postJson('/api/register', $this->payload())->assertStatus(429)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Quá nhiều lần đăng ký. Vui lòng thử lại sau.')
            ->assertHeader('Retry-After');
        $this->assertDatabaseCount('nguoi_dung', 0);
    }
}
