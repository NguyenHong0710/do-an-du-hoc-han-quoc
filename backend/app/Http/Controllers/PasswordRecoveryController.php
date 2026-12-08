<?php

namespace App\Http\Controllers;

use App\Exceptions\PasswordRecoveryException;
use App\Http\Requests\PasswordRecoveryRequest;
use App\Services\PasswordRecovery;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\JsonResponse;
use Throwable;

class PasswordRecoveryController extends Controller
{
    public function __construct(private readonly PasswordRecovery $recovery) {}

    public function send(PasswordRecoveryRequest $request): JsonResponse
    {
        return $this->run($request, 'send', function () use ($request) {
            $this->recovery->send($request->validated('email'));

            return ['message' => 'Nếu tài khoản đủ điều kiện, mã OTP sẽ được gửi đến email của bạn. Vui lòng kiểm tra cả thư rác.',
                'data' => ['resend_after' => 60, 'expires_in' => 300]];
        });
    }

    public function verify(PasswordRecoveryRequest $request): JsonResponse
    {
        return $this->run($request, 'verify', fn () => [
            'message' => 'Xác minh thành công. Vui lòng đặt mật khẩu mới.',
            'data' => ['reset_token' => $this->recovery->verify($request->validated('email'), $request->validated('otp')), 'expires_in' => 300],
        ]);
    }

    public function reset(PasswordRecoveryRequest $request): JsonResponse
    {
        return $this->run($request, 'reset', function () use ($request) {
            $this->recovery->reset($request->validated('email'), $request->validated('reset_token'), $request->validated('password'));

            return ['message' => 'Đặt lại mật khẩu thành công. Vui lòng đăng nhập bằng mật khẩu mới.', 'data' => null];
        });
    }

    private function run(PasswordRecoveryRequest $request, string $action, Closure $callback): JsonResponse
    {
        try {
            $this->recovery->ensureAvailable();
            $this->recovery->limitIp($request->ip(), $action);

            return response()->json(['success' => true, ...$callback()])->header('Cache-Control', 'no-store');
        } catch (PasswordRecoveryException $exception) {
            $headers = ['Cache-Control' => 'no-store'];
            if ($exception->retryAfter) {
                $headers['Retry-After'] = (string) $exception->retryAfter;
            }

            return response()->json(['success' => false, 'message' => $exception->getMessage(), 'errors' => null], $exception->status, $headers);
        } catch (LockTimeoutException) {
            return response()->json(['success' => false, 'message' => 'Yêu cầu đang được xử lý. Vui lòng thử lại.', 'errors' => null], 429,
                ['Retry-After' => '2', 'Cache-Control' => 'no-store']);
        } catch (Throwable) {
            // Do not expose/log request secrets, SMTP exceptions, or SQL bindings.
            return response()->json(['success' => false, 'message' => 'Không thể xử lý yêu cầu lúc này. Vui lòng yêu cầu mã mới sau.', 'errors' => null], 503)
                ->header('Cache-Control', 'no-store');
        }
    }
}
