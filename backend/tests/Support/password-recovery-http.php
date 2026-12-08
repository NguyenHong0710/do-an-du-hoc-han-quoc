<?php

use App\Mail\PasswordRecoveryOtp;
use App\Models\NguoiDung;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// CLI-only bridge for browser tests: fake accounts, SQLite and cache under a guarded temporary root.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$root = realpath($input['root']);
$temp = realpath(sys_get_temp_dir());
if (! $root || ! str_starts_with($root, $temp.DIRECTORY_SEPARATOR.'hp-test-storage-browser-')) {
    exit(2);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$test = new class('browser') extends TestCase {};
$app = $test->createApplication(); // Removes every live DB connection BEFORE bootstrap.
$app->useStoragePath($root);
$app['config']->set([
    'database.connections.sqlite.database' => $root.'/browser.sqlite',
    'cache.stores.recovery_browser' => ['driver' => 'file', 'path' => $root.'/cache', 'lock_path' => $root.'/cache'],
    'jwt.cache_store' => 'recovery_browser',
    'password_recovery.enabled' => true, 'password_recovery.mailer' => 'array',
    'hashing.bcrypt.rounds' => 4,
]);
DB::purge();
Mail::fake();
if (($input['mode'] ?? '') === 'init') {
    if (is_file($root.'/browser.sqlite')) {
        exit(3);
    }
    touch($root.'/browser.sqlite');
    (require database_path('migrations/2026_09_18_000001_create_nguoi_dung_table.php'))->up();
    NguoiDung::forceCreate(['email' => 'browser@example.invalid', 'password' => 'OldBrowser@123', 'role' => 'STUDENT', 'trang_thai' => 'HOAT_DONG']);
    echo json_encode(['ready' => true]);
    exit;
}
$path = $input['path'];
if (! is_file($root.'/browser.sqlite') || ! in_array($path, ['/api/password/otp', '/api/password/verify', '/api/password/reset', '/api/login', '/api/me'], true)) {
    exit(4);
}
$server = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.45'];
if (isset($input['bearer'])) {
    $server['HTTP_AUTHORIZATION'] = 'Bearer '.$input['bearer'];
}
$request = Request::create($path, $input['method'] ?? 'POST', [], [], [], $server, json_encode($input['payload'] ?? []));
$kernel = $app->make(Kernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
$mail = Mail::sent(PasswordRecoveryOtp::class)->last();
// The OTP stays in the test runner's memory and is NEVER passed through the API response to the browser.
echo json_encode(['status' => $response->getStatusCode(), 'body' => json_decode($response->getContent(), true),
    'headers' => ['content-type' => 'application/json', 'cache-control' => 'no-store', 'retry-after' => $response->headers->get('Retry-After', '0')],
    'test_otp' => $mail?->otp]);
