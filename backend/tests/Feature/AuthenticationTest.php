<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('testing', config('app.env'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());

        // Only build the account table in memory; no Artisan migration commands.
        (require database_path('migrations/2026_09_18_000001_create_nguoi_dung_table.php'))->up();
    }

    private function account(string $status = 'HOAT_DONG', string $role = 'ADMIN'): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill([
            'email' => 'admin@duhoc.test',
            'password' => 'DuHocDemo@123',
            'role' => $role,
            'trang_thai' => $status,
        ])->save();

        return $account;
    }

    private function login(array $overrides = []): TestResponse
    {
        return $this->postJson('/api/login', array_replace([
            'email' => 'admin@duhoc.test',
            'password' => 'DuHocDemo@123',
        ], $overrides));
    }

    private function bearer(string $method, string $path, string $token): TestResponse
    {
        // Each request must reauthenticate instead of reusing a cached guard user.
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, $path, [], ['Authorization' => 'Bearer '.$token]);
    }

    public function test_login_returns_a_signed_jwt_and_safe_account_fields(): void
    {
        $account = $this->account();
        $passwordHash = $account->password;
        $response = $this->login(['email' => ' ADMIN@DUHOC.TEST ']);

        $response->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('data.token_type', 'Bearer')
            ->assertJsonPath('data.nguoi_dung', [
                'id' => $account->id, 'email' => $account->email,
                'role' => 'ADMIN', 'trang_thai' => 'HOAT_DONG',
            ])->assertJsonMissingPath('data.nguoi_dung.password');

        $token = $response->json('data.token');
        $this->assertCount(3, explode('.', $token));
        $payload = app('tymon.jwt')->setToken($token)->getPayload();
        $this->assertSame((string) $account->id, $payload->get('sub'));
        $this->assertSame(1440 * 60, $payload->get('exp') - $payload->get('iat'));
        $this->assertFalse($payload->hasKey('password'));
        $this->assertSame($passwordHash, $account->fresh()->password);
        $this->assertTrue(Hash::check('DuHocDemo@123', $account->fresh()->password));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
    }

    public function test_all_three_roles_can_login_and_are_returned_correctly(): void
    {
        $account = $this->account();
        foreach (['ADMIN', 'STAFF', 'STUDENT'] as $role) {
            $account->forceFill(['role' => $role])->save();
            $this->login()->assertOk()->assertJsonPath('data.nguoi_dung.role', $role);
        }
    }

    public function test_wrong_password_and_unknown_email_return_the_same_error_without_tokens(): void
    {
        $this->account();
        $wrong = $this->login(['password' => 'wrong-password']);
        $unknown = $this->login(['email' => 'unknown@duhoc.test']);

        $wrong->assertUnauthorized()->assertJsonPath('success', false)->assertJsonMissingPath('data.token');
        $unknown->assertUnauthorized()->assertExactJson($wrong->json());
    }

    public function test_locked_account_cannot_login_or_receive_a_token(): void
    {
        $this->account('BI_KHOA');
        $this->login()->assertForbidden()->assertExactJson([
            'success' => false, 'message' => 'Tài khoản đã bị khóa.', 'errors' => null,
        ]);
    }

    public function test_invalid_input_has_consistent_validation_json(): void
    {
        $this->postJson('/api/login', [])->assertUnprocessable()
            ->assertJsonPath('success', false)->assertJsonValidationErrors(['email', 'password']);
        $this->login(['email' => ['invalid'], 'password' => ['invalid']])
            ->assertUnprocessable()->assertJsonValidationErrors(['email', 'password']);
        $this->login(['email' => 'not-an-email'])->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_protected_endpoints_without_tokens_return_json_401_even_without_accept_header(): void
    {
        $this->get('/api/me')->assertUnauthorized()->assertExactJson([
            'success' => false,
            'message' => 'Chưa xác thực hoặc token không còn hợp lệ.',
            'errors' => null,
        ]);
        $this->post('/api/logout')->assertUnauthorized()->assertJsonPath('success', false);
    }

    public function test_me_with_login_token_returns_only_the_correct_account(): void
    {
        $account = $this->account();
        $token = $this->login()->json('data.token');
        $this->bearer('GET', '/api/me', $token)->assertOk()->assertExactJson([
            'success' => true,
            'message' => 'Thông tin tài khoản hiện tại.',
            'data' => ['nguoi_dung' => [
                'id' => $account->id, 'email' => $account->email,
                'role' => 'ADMIN', 'trang_thai' => 'HOAT_DONG',
            ]],
        ]);
    }

    public function test_logout_revokes_only_the_current_token_and_revoked_token_cannot_be_reused(): void
    {
        $this->account();
        $first = $this->login()->json('data.token');
        $second = $this->login()->json('data.token');

        $this->bearer('POST', '/api/logout', $first)->assertOk()->assertJsonPath('success', true);
        $this->travel(2)->minutes(); // Blacklist must persist beyond the logout request.
        $this->bearer('GET', '/api/me', $first)->assertUnauthorized();
        $this->bearer('POST', '/api/logout', $first)->assertUnauthorized();
        $this->bearer('GET', '/api/me', $second)->assertOk();
    }

    public function test_invalid_or_expired_token_cannot_authenticate(): void
    {
        $account = $this->account();
        $token = app('tymon.jwt')->fromUser($account);
        $this->bearer('GET', '/api/me', 'invalid-token')->assertUnauthorized();
        $parts = explode('.', $token);
        $parts[2][0] = $parts[2][0] === 'A' ? 'B' : 'A';
        $this->bearer('GET', '/api/me', implode('.', $parts))->assertUnauthorized();
        $this->travel(1441)->minutes();
        $this->bearer('GET', '/api/me', $token)->assertUnauthorized();
    }

    public function test_query_body_and_cookie_tokens_cannot_replace_a_bearer_header(): void
    {
        $token = app('tymon.jwt')->fromUser($this->account());
        $this->getJson('/api/me?token='.$token)->assertUnauthorized();
        $this->postJson('/api/logout', ['token' => $token])->assertUnauthorized();
        $this->withUnencryptedCookie('token', $token)->getJson('/api/me')->assertUnauthorized();
    }

    public function test_locking_account_disables_its_existing_token(): void
    {
        $account = $this->account();
        $token = $this->login()->json('data.token');
        $this->bearer('GET', '/api/me', $token)->assertOk();
        $account->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->bearer('GET', '/api/me', $token)->assertUnauthorized();
        $this->bearer('POST', '/api/logout', $token)->assertUnauthorized();
    }

    public function test_web_session_cannot_replace_a_bearer_token(): void
    {
        $this->actingAs($this->account(), 'web');
        $this->getJson('/api/me')->assertUnauthorized();
    }

    public function test_login_is_rate_limited_with_consistent_json(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->login()->assertUnauthorized();
        }
        $this->login()->assertStatus(429)->assertJsonPath('success', false)
            ->assertJsonStructure(['message', 'errors'])->assertHeader('Retry-After');
    }

    public function test_cors_does_not_allow_wildcard_origins_with_credentials(): void
    {
        $this->assertFalse(config('cors.supports_credentials'));
        $this->options('/api/login', [], [
            'Origin' => 'http://localhost:5173',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Content-Type, Authorization',
        ])->assertSuccessful()->assertHeaderMissing('Access-Control-Allow-Credentials');
    }
}
