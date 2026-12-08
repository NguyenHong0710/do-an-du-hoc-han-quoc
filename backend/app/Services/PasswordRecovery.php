<?php

namespace App\Services;

use App\Exceptions\PasswordRecoveryException;
use App\Mail\PasswordRecoveryOtp;
use App\Models\NguoiDung;
use App\Support\PhienJwt;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Throwable;

use function Illuminate\Support\defer;

class PasswordRecovery
{
    private const PREFIX = 'hp:password-recovery:';

    private const INVALID_OTP = 'Mã OTP không hợp lệ, đã hết hạn hoặc đã được sử dụng.';

    private const INVALID_GRANT = 'Quyền đặt lại mật khẩu không hợp lệ hoặc đã hết hạn. Vui lòng yêu cầu mã mới.';

    public function ensureAvailable(): void
    {
        $mailer = config('password_recovery.mailer');
        $transport = config("mail.mailers.{$mailer}.transport");
        // In particular, log/failover mailers must never receive OTPs.
        if (! config('password_recovery.enabled')
            || ! ($transport === 'smtp' || (app()->environment('testing') && $transport === 'array'))) {
            throw new PasswordRecoveryException('Chức năng khôi phục mật khẩu chưa sẵn sàng. Vui lòng liên hệ trung tâm.', 503);
        }
    }

    public function limitIp(string $ip, string $action): void
    {
        $this->withLock('ip:'.$this->digest($ip), function () use ($ip, $action) {
            $this->hit('ip:'.$action.':'.$this->digest($ip), $action === 'send' ? 20 : 60, $action === 'send' ? 3600 : 60);
        });
    }

    public function send(string $email): void
    {
        $this->withLock('email:'.$this->digest($email), function () use ($email) {
            $key = $this->stateKey($email);
            $old = $this->cache()->get($key);
            $cooldown = $this->cache()->get(self::PREFIX.'cooldown:'.$this->digest($email), 0);
            if ($cooldown > now()->timestamp) {
                throw new PasswordRecoveryException('Vui lòng chờ trước khi yêu cầu mã mới.', 429, $cooldown - now()->timestamp);
            }
            $this->hit('email:'.$this->digest($email), 5, 3600);
            do {
                $otp = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } while ($old && isset($old['otp_hash'], $old['nonce'])
                && hash_equals($old['otp_hash'], $this->digest('otp:'.$old['nonce'].':'.$otp)));

            $account = NguoiDung::where('email', $email)->first();
            $eligible = $this->eligible($account);
            $nonce = bin2hex(random_bytes(16));
            $this->put($key, [
                'phase' => 'otp', 'nonce' => $nonce,
                'otp_hash' => $this->digest('otp:'.$nonce.':'.$otp), 'attempts' => 0,
                'account_id' => $eligible ? $account->getKey() : null,
                'fingerprint' => $eligible ? $this->fingerprint($account) : $this->digest($nonce),
                'expires_at' => now()->timestamp + 300,
            ], 300);
            $this->put(self::PREFIX.'cooldown:'.$this->digest($email), now()->timestamp + 60, 60);

            // SMTP runs after the generic HTTP response; SMTP latency/failure cannot reveal account existence.
            // No queue payload, plaintext cache, or log ever contains the OTP.
            defer(function () use ($eligible, $email, $otp) {
                if (! $eligible) {
                    return;
                }
                try {
                    Mail::mailer(config('password_recovery.mailer'))->to($email)->send(new PasswordRecoveryOtp($otp));
                } catch (Throwable) {
                    // Never log the exception: SMTP diagnostics may contain credentials or message contents.
                    Log::warning('HP password recovery: email delivery failed.');
                }
            });
        });
    }

    public function verify(string $email, string $otp): string
    {
        return $this->withLock('email:'.$this->digest($email), function () use ($email, $otp) {
            $state = $this->cache()->get($this->stateKey($email));
            if (! $state || $state['phase'] !== 'otp' || $state['expires_at'] <= now()->timestamp || $state['attempts'] >= 5) {
                throw new PasswordRecoveryException(self::INVALID_OTP);
            }
            $state['attempts']++;
            $this->put($this->stateKey($email), $state, $state['expires_at'] - now()->timestamp);
            $account = $state['account_id'] ? NguoiDung::find($state['account_id']) : null;
            if (! hash_equals($state['otp_hash'], $this->digest('otp:'.$state['nonce'].':'.$otp))
                || ! $this->matches($account, $state, $email)) {
                throw new PasswordRecoveryException(self::INVALID_OTP);
            }

            // Atomic claim also prevents replay if an unusually slow worker outlives its outer lock lease.
            $this->claim('otp:'.$state['nonce'], self::INVALID_OTP);
            $token = bin2hex(random_bytes(32));
            $state['phase'] = 'verified';
            $state['grant_hash'] = $this->digest('grant:'.$token);
            $state['expires_at'] = now()->timestamp + 300;
            $this->put($this->stateKey($email), $state, 300);

            return $token;
        });
    }

    public function reset(string $email, string $token, string $password): void
    {
        $this->withLock('email:'.$this->digest($email), function () use ($email, $token, $password) {
            $state = $this->cache()->get($this->stateKey($email));
            if (! $state || $state['phase'] !== 'verified' || $state['expires_at'] <= now()->timestamp
                || ! hash_equals($state['grant_hash'], $this->digest('grant:'.$token))) {
                throw new PasswordRecoveryException(self::INVALID_GRANT);
            }
            // Consume before any database changes. A failed attempt must restart verification, never replay.
            $this->claim('grant:'.$state['grant_hash'], self::INVALID_GRANT);
            $state['phase'] = 'consumed';
            $this->put($this->stateKey($email), $state, 300);

            $oldVersion = null;
            $newVersion = null;
            $sessionKey = 'jwt:phien:'.$state['account_id'];
            $connection = DB::connection();
            try {
                $connection->beginTransaction();
                $account = NguoiDung::lockForUpdate()->find($state['account_id']);
                if (! $this->matches($account, $state, $email)) {
                    throw new PasswordRecoveryException(self::INVALID_GRANT);
                }
                $oldVersion = $this->cache()->get($sessionKey);
                $account->password = $password; // Existing model applies the password hash.
                $account->save();
                PhienJwt::thuHoi($account->getKey());
                $newVersion = $this->cache()->get($sessionKey);
                if (! is_string($newVersion) || $newVersion === $oldVersion) {
                    throw new RuntimeException('Session revocation failed.');
                }
                $connection->commit();
            } catch (Throwable $exception) {
                // Keep the row lock during compensation. Explicit rollback also covers a failed COMMIT.
                // Never restore an old session version after the database has already committed.
                if ($connection->getPdo()->inTransaction()) {
                    try {
                        if ($newVersion !== null && $this->cache()->get($sessionKey) === $newVersion) {
                            $restored = $oldVersion === null
                                ? $this->cache()->forget($sessionKey)
                                : $this->cache()->forever($sessionKey, $oldVersion);
                            if (! $restored) {
                                throw new RuntimeException('Session rollback failed.');
                            }
                        }
                    } finally {
                        $connection->rollBack();
                    }
                }
                throw $exception;
            }
        });
    }

    private function eligible(?NguoiDung $account): bool
    {
        return $account && $account->trang_thai === 'HOAT_DONG'
            && in_array($account->role, ['ADMIN', 'STAFF', 'STUDENT'], true);
    }

    private function matches(?NguoiDung $account, array $state, string $email): bool
    {
        return $this->eligible($account) && $account->email === $email
            && hash_equals($state['fingerprint'], $this->fingerprint($account));
    }

    private function fingerprint(NguoiDung $account): string
    {
        // Invalidate pending recovery after a password/email/role change by an administrator.
        return $this->digest($account->getKey().'|'.$account->email.'|'.$account->role.'|'.$account->password);
    }

    private function digest(string $value): string
    {
        // A keyed digest prevents offline brute force of the six-digit OTP from a cache dump.
        return hash_hmac('sha256', $value, config('app.key'));
    }

    private function stateKey(string $email): string
    {
        return self::PREFIX.'state:'.$this->digest($email);
    }

    private function cache()
    {
        // Existing persistent JWT cache; never use the application's database cache by accident.
        return Cache::store(config('jwt.cache_store'));
    }

    private function put(string $key, mixed $value, int $seconds): void
    {
        if ($seconds <= 0 || ! $this->cache()->put($key, $value, $seconds)) {
            throw new RuntimeException('Recovery cache unavailable.');
        }
    }

    private function claim(string $key, string $message): void
    {
        if (! $this->cache()->add(self::PREFIX.'used:'.$key, true, 600)) {
            throw new PasswordRecoveryException($message);
        }
    }

    private function hit(string $key, int $maximum, int $seconds): void
    {
        $key = self::PREFIX.'limit:'.$key;
        $bucket = $this->cache()->get($key);
        if (! $bucket || $bucket['until'] <= now()->timestamp) {
            $bucket = ['count' => 0, 'until' => now()->timestamp + $seconds];
        }
        if ($bucket['count'] >= $maximum) {
            throw new PasswordRecoveryException('Quá nhiều yêu cầu khôi phục mật khẩu. Vui lòng thử lại sau.', 429, $bucket['until'] - now()->timestamp);
        }
        $bucket['count']++;
        $this->put($key, $bucket, $bucket['until'] - now()->timestamp);
    }

    private function withLock(string $key, Closure $callback): mixed
    {
        return $this->cache()->lock(self::PREFIX.'lock:'.$key, 30)->block(2, $callback);
    }
}
