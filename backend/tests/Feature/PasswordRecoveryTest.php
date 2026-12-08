<?php

namespace Tests\Feature;

use App\Mail\PasswordRecoveryOtp;
use App\Models\NguoiDung;
use App\Support\PhienJwt;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class PasswordRecoveryTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('testing', config('app.env'));
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        $this->assertSame('array', config('jwt.cache_store'));
        $this->assertSame('array', config('mail.default'));
        config(['password_recovery.enabled' => true, 'password_recovery.mailer' => 'array']);
        (require database_path('migrations/2026_09_18_000001_create_nguoi_dung_table.php'))->up();
        Mail::fake();
    }

    private function account(string $role = 'STUDENT', string $status = 'HOAT_DONG'): NguoiDung
    {
        return NguoiDung::forceCreate(['email' => 'audit'.(NguoiDung::count() + 1).'@example.invalid',
            'password' => 'OldAudit@123', 'role' => $role, 'trang_thai' => $status]);
    }

    private function sendOtp(NguoiDung $user): string
    {
        $this->postJson('/api/password/otp', ['email' => $user->email])->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $mail = Mail::sent(PasswordRecoveryOtp::class)->last();
        $this->assertNotNull($mail);
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $mail->otp);

        return $mail->otp;
    }

    private function grant(NguoiDung $user): string
    {
        return $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $this->sendOtp($user)])
            ->assertOk()->json('data.reset_token');
    }

    private function resetPayload(NguoiDung $user, string $grant): array
    {
        return ['email' => $user->email, 'reset_token' => $grant, 'password' => 'NewAudit@123', 'password_confirmation' => 'NewAudit@123'];
    }

    private function me(string $token)
    {
        $this->app['auth']->forgetGuards();

        return $this->getJson('/api/me', ['Authorization' => 'Bearer '.$token]);
    }

    public static function roles(): array
    {
        return [['ADMIN'], ['STAFF'], ['STUDENT']];
    }

    #[DataProvider('roles')]
    public function test_complete_recovery_preserves_roles_and_revokes_only_target_sessions(string $role): void
    {
        $user = $this->account($role);
        $other = $this->account();
        $before = $user->fresh()->getAttributes();
        $old = [app('tymon.jwt')->fromUser($user), app('tymon.jwt')->fromUser($user)];
        $otherToken = app('tymon.jwt')->fromUser($other);
        $grant = $this->grant($user);
        foreach ($old as $token) {
            $this->me($token)->assertOk();
        }
        $this->assertSame($before, $user->fresh()->getAttributes());
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertOk();
        foreach ($old as $token) {
            $this->me($token)->assertUnauthorized();
        }
        $this->me($otherToken)->assertOk();
        $this->assertSame($role, $user->fresh()->role);
        $this->assertSame('HOAT_DONG', $user->fresh()->trang_thai);
        $this->assertSame($user->email, $user->fresh()->email);
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'OldAudit@123'])->assertUnauthorized();
        $this->app['auth']->forgetGuards();
        $new = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'NewAudit@123'])->assertOk()->json('data.token');
        $this->me($new)->assertOk()->assertJsonPath('data.nguoi_dung.role', $role);
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertUnprocessable();
    }

    public function test_unknown_locked_and_active_emails_have_identical_send_responses(): void
    {
        $active = $this->account();
        $locked = $this->account('STAFF', 'BI_KHOA');
        $responses = [];
        foreach ([$active->email, $locked->email, 'unknown@example.invalid'] as $email) {
            $responses[] = $this->postJson('/api/password/otp', ['email' => $email])->assertOk()->json();
        }
        $this->assertSame($responses[0], $responses[1]);
        $this->assertSame($responses[0], $responses[2]);
        Mail::assertSent(PasswordRecoveryOtp::class, 1);
        $this->assertTrue(Hash::check('OldAudit@123', $locked->fresh()->password));
    }

    public function test_email_validation_normalization_and_no_role_injection(): void
    {
        foreach (['not-email', '', ['array'], str_repeat('a', 255).'@example.invalid'] as $email) {
            $this->postJson('/api/password/otp', ['email' => $email])->assertUnprocessable()->assertJsonValidationErrors('email');
        }
        $user = $this->account();
        $this->postJson('/api/password/otp', ['email' => $user->email, 'role' => 'ADMIN'])->assertUnprocessable();
        $this->postJson('/api/password/otp', ['email' => ' '.strtoupper($user->email).' '])->assertOk();
        Mail::assertSent(PasswordRecoveryOtp::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_five_wrong_attempts_exhaust_the_otp(): void
    {
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $wrong = $otp === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $wrong])->assertUnprocessable();
        }
        $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertUnprocessable();
        $this->assertTrue(Hash::check('OldAudit@123', $user->fresh()->password));
    }

    public function test_otp_is_valid_after_four_wrong_attempts_but_cannot_be_reused(): void
    {
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $wrong = $otp === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $wrong])->assertUnprocessable();
        }
        $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertOk();
        $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertUnprocessable();
    }

    public function test_otp_expires_at_five_minutes(): void
    {
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $this->travel(300)->seconds();
        $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertUnprocessable();
    }

    public function test_resend_cooldown_and_replacement_of_old_otp_and_grant(): void
    {
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $this->postJson('/api/password/otp', ['email' => $user->email])->assertStatus(429)->assertHeader('Retry-After', '60');
        $this->travel(60)->seconds();
        $replacement = $this->sendOtp($user);
        $this->assertNotSame($otp, $replacement);
        $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertUnprocessable();
        $grant = $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $replacement])->assertOk()->json('data.reset_token');
        $this->travel(60)->seconds();
        $this->sendOtp($user);
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertUnprocessable();
    }

    public function test_grant_is_bound_to_account_and_expires(): void
    {
        $user = $this->account();
        $other = $this->account();
        $grant = $this->grant($user);
        $this->postJson('/api/password/reset', $this->resetPayload($other, $grant))->assertUnprocessable();
        $this->travel(300)->seconds();
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertUnprocessable();
        foreach ([$user, $other] as $u) {
            $this->assertTrue(Hash::check('OldAudit@123', $u->fresh()->password));
        }
    }

    public function test_reset_cannot_bypass_otp_and_validation_does_not_consume_grant(): void
    {
        $user = $this->account();
        $this->postJson('/api/password/reset', $this->resetPayload($user, str_repeat('a', 64)))->assertUnprocessable();
        $grant = $this->grant($user);
        $payload = $this->resetPayload($user, $grant);
        foreach ([
            ['password_confirmation' => 'WrongConfirm@123'],
            ['password' => '12345678', 'password_confirmation' => '12345678'],
            ['password' => 'abcdefgh', 'password_confirmation' => 'abcdefgh'],
            ['password' => str_repeat('a', 72).'1', 'password_confirmation' => str_repeat('a', 72).'1'],
            ['password' => "Audit\0@123", 'password_confirmation' => "Audit\0@123"],
        ] as $invalid) {
            $this->postJson('/api/password/reset', array_replace($payload, $invalid))->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->postJson('/api/password/reset', $payload)->assertOk();
    }

    public function test_lock_after_send_or_verify_blocks_recovery(): void
    {
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $user->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertUnprocessable();
        $other = $this->account();
        $grant = $this->grant($other);
        $other->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->postJson('/api/password/reset', $this->resetPayload($other, $grant))->assertUnprocessable();
        $this->assertSame('BI_KHOA', $other->fresh()->trang_thai);
        $this->assertTrue(Hash::check('OldAudit@123', $other->fresh()->password));
    }

    public function test_password_changed_elsewhere_invalidates_pending_recovery(): void
    {
        $user = $this->account();
        $grant = $this->grant($user);
        $user->password = 'AdminChanged@123';
        $user->save();
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertUnprocessable();
        $this->assertTrue(Hash::check('AdminChanged@123', $user->fresh()->password));
    }

    public function test_email_send_limit_is_five_per_hour_even_from_different_ips(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.'.($i + 1)])
                ->postJson('/api/password/otp', ['email' => 'unknown@example.invalid'])->assertOk();
            $this->travel(60)->seconds();
        }
        $this->postJson('/api/password/otp', ['email' => 'unknown@example.invalid'])->assertStatus(429);
        Mail::assertNothingSent();
    }

    public function test_ip_send_limit_cannot_be_bypassed_with_different_emails(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->postJson('/api/password/otp', ['email' => 'unknown'.$i.'@example.invalid'])->assertOk();
        }
        $this->postJson('/api/password/otp', ['email' => 'unknown20@example.invalid'])->assertStatus(429);
        Mail::assertNothingSent();
    }

    public function test_verify_and_reset_are_ip_limited(): void
    {
        foreach (['verify' => ['email' => 'unknown@example.invalid', 'otp' => '123456'],
            'reset' => ['email' => 'unknown@example.invalid', 'reset_token' => str_repeat('a', 64), 'password' => 'Audit@123', 'password_confirmation' => 'Audit@123']] as $action => $payload) {
            for ($i = 0; $i < 60; $i++) {
                $this->postJson('/api/password/'.$action, $payload)->assertUnprocessable();
            }
            $this->postJson('/api/password/'.$action, $payload)->assertStatus(429)->assertHeader('Retry-After');
        }
    }

    public function test_disabled_feature_or_log_mailer_never_sends_or_changes_account(): void
    {
        $user = $this->account();
        $before = $user->fresh()->getAttributes();
        config(['password_recovery.enabled' => false]);
        $this->postJson('/api/password/otp', ['email' => $user->email])->assertStatus(503);
        config(['password_recovery.enabled' => true, 'password_recovery.mailer' => 'log']);
        $this->postJson('/api/password/otp', ['email' => $user->email])->assertStatus(503);
        Mail::assertNothingSent();
        $this->assertSame($before, $user->fresh()->getAttributes());
    }

    public static function cacheFailures(): array
    {
        return [['false'], ['exception']];
    }

    #[DataProvider('cacheFailures')]
    public function test_revocation_failure_rolls_back_password_and_keeps_old_sessions(string $mode): void
    {
        $user = $this->account();
        $old = app('tymon.jwt')->fromUser($user);
        $grant = $this->grant($user);
        $hash = $user->password;
        $version = PhienJwt::hienTai($user->id);
        $store = Cache::store(config('jwt.cache_store'));
        $mock = \Mockery::mock($store)->makePartial();
        $failure = $mock->shouldReceive('forever')->once()->with('jwt:phien:'.$user->id, \Mockery::type('string'));
        if ($mode === 'exception') {
            $failure->andThrow(new RuntimeException('secret-sentinel'));
        } else {
            $failure->andReturn(false);
        }
        Cache::shouldReceive('store')->with(config('jwt.cache_store'))->andReturn($mock);
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertStatus(503)->assertDontSee('secret-sentinel');
        $this->assertSame($hash, $user->fresh()->password);
        $this->assertSame($version, PhienJwt::hienTai($user->id));
        $this->me($old)->assertOk();
        $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertUnprocessable();
    }

    public function test_database_failure_preserves_password_and_sessions(): void
    {
        $user = $this->account();
        $old = app('tymon.jwt')->fromUser($user);
        $grant = $this->grant($user);
        NguoiDung::updating(fn () => throw new RuntimeException('database-secret-sentinel'));
        try {
            $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertStatus(503)->assertDontSee('database-secret-sentinel');
        } finally {
            NguoiDung::flushEventListeners();
        }
        $this->assertTrue(Hash::check('OldAudit@123', $user->fresh()->password));
        $this->me($old)->assertOk();
    }

    public function test_commit_failure_restores_session_version_and_password(): void
    {
        $user = $this->account();
        $old = app('tymon.jwt')->fromUser($user);
        $grant = $this->grant($user);
        $this->app['events']->listen(TransactionCommitting::class, fn () => throw new RuntimeException('Simulated precommit failure'));
        try {
            $this->postJson('/api/password/reset', $this->resetPayload($user, $grant))->assertStatus(503);
        } finally {
            $this->app['events']->forget(TransactionCommitting::class);
        }
        $this->assertTrue(Hash::check('OldAudit@123', $user->fresh()->password));
        $this->me($old)->assertOk();
    }

    public function test_cache_contains_neither_plain_otp_nor_plain_grant(): void
    {
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $key = 'hp:password-recovery:state:'.hash_hmac('sha256', $user->email, config('app.key'));
        $state = Cache::store(config('jwt.cache_store'))->get($key);
        $this->assertArrayNotHasKey('otp', $state);
        $this->assertNotSame($otp, $state['otp_hash']);
        $this->assertSame(hash_hmac('sha256', 'otp:'.$state['nonce'].':'.$otp, config('app.key')), $state['otp_hash']);
        $grant = $this->postJson('/api/password/verify', ['email' => $user->email, 'otp' => $otp])->assertOk()->json('data.reset_token');
        $state = Cache::store(config('jwt.cache_store'))->get($key);
        $this->assertArrayNotHasKey('reset_token', $state);
        $this->assertStringNotContainsString($grant, json_encode($state));
        $this->assertStringNotContainsString($user->password, json_encode($state));
    }

    public function test_mail_body_renders_the_code_and_expiry(): void
    {
        $body = (new PasswordRecoveryOtp('012345'))->render();
        $this->assertStringContainsString('012345', $body);
        $this->assertStringContainsString('5 phút', $body);
    }

    private function prepareConcurrentDatabase(): string
    {
        $root = storage_path();
        $this->assertStringStartsWith(realpath(sys_get_temp_dir()).DIRECTORY_SEPARATOR.'hp-test-storage-', realpath($root));
        touch($root.'/concurrency.sqlite');
        config([
            'database.connections.sqlite.database' => $root.'/concurrency.sqlite',
            'cache.stores.recovery_concurrency' => ['driver' => 'file', 'path' => $root.'/shared-cache', 'lock_path' => $root.'/shared-cache'],
            'jwt.cache_store' => 'recovery_concurrency',
        ]);
        DB::purge();
        $this->assertSame($root.'/concurrency.sqlite', DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_09_18_000001_create_nguoi_dung_table.php'))->up();

        return $root;
    }

    private function race(string $root, string $action, array $payload): void
    {
        $processes = [];
        try {
            for ($i = 0; $i < 2; $i++) {
                $process = new Process([PHP_BINARY, base_path('tests/Support/password-recovery-worker.php')]);
                $process->setInput(json_encode(['root' => $root, 'action' => $action, 'payload' => $payload, 'worker' => $i]));
                $process->setTimeout(60);
                $process->start();
                $processes[] = $process;
            }
            $deadline = microtime(true) + 30;
            while (! is_file($root.'/ready-0') || ! is_file($root.'/ready-1')) {
                if (microtime(true) > $deadline) {
                    $this->fail('Isolated workers did not become ready.');
                }
                usleep(10000);
            }
            touch($root.'/go');
            $statuses = [];
            foreach ($processes as $process) {
                $process->wait();
                $this->assertSame(0, $process->getExitCode(), 'Isolated worker failed.');
                $statuses[] = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR)['status'];
            }
            sort($statuses);
            $this->assertSame([200, 422], $statuses, 'Exactly one concurrent request must succeed.');
        } finally {
            foreach ($processes as $process) {
                if ($process->isRunning()) {
                    $process->stop();
                }
            }
        }
    }

    public function test_concurrent_workers_can_verify_an_otp_only_once(): void
    {
        $root = $this->prepareConcurrentDatabase();
        $user = $this->account();
        $otp = $this->sendOtp($user);
        $this->race($root, 'verify', ['email' => $user->email, 'otp' => $otp]);
        $this->assertTrue(Hash::check('OldAudit@123', $user->fresh()->password));
    }

    public function test_concurrent_workers_can_use_a_reset_grant_only_once(): void
    {
        $root = $this->prepareConcurrentDatabase();
        $user = $this->account();
        $old = app('tymon.jwt')->fromUser($user);
        $grant = $this->grant($user);
        $this->race($root, 'reset', $this->resetPayload($user, $grant));
        $this->assertTrue(Hash::check('NewAudit@123', $user->fresh()->password));
        $this->me($old)->assertUnauthorized();
    }

    public function test_smtp_failure_is_generic_and_never_logs_secrets(): void
    {
        $user = $this->account();
        $before = $user->fresh()->getAttributes();
        $delivery = \Mockery::mock();
        $delivery->shouldReceive('to')->once()->with($user->email)->andReturnSelf();
        $delivery->shouldReceive('send')->once()->andThrow(new RuntimeException('SMTP-secret-sentinel'));
        Mail::shouldReceive('mailer')->once()->with('array')->andReturn($delivery);
        Log::spy();
        $response = $this->postJson('/api/password/otp', ['email' => $user->email])->assertOk();
        $unknown = $this->postJson('/api/password/otp', ['email' => 'unknown@example.invalid'])->assertOk();
        $this->assertSame($response->json(), $unknown->json());
        $response->assertDontSee('SMTP-secret-sentinel');
        Log::shouldHaveReceived('warning')->once()->with('HP password recovery: email delivery failed.');
        Log::shouldNotHaveReceived('error');
        $this->assertSame($before, $user->fresh()->getAttributes());
    }

    public function test_otp_mailer_requires_tls_and_preserves_existing_mailers(): void
    {
        $this->assertSame('smtp', config('mail.mailers.hp_otp.transport'));
        $this->assertTrue(config('mail.mailers.hp_otp.require_tls'));
        $this->assertSame(['smtp', 'log'], config('mail.mailers.failover.mailers'));
        $this->assertSame(['ses', 'postmark'], config('mail.mailers.roundrobin.mailers'));
    }
}
