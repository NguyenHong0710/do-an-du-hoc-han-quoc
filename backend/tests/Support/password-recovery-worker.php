<?php

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

// Test-only worker. Never boot with live connections or a non-temporary database.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'testing';
$input = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$root = realpath($input['root']);
$temp = realpath(sys_get_temp_dir());
if (! $root || ! str_starts_with($root, $temp.DIRECTORY_SEPARATOR.'hp-test-storage-')
    || ! is_file($root.'/concurrency.sqlite')
    || ! in_array($input['action'], ['verify', 'reset'], true)) {
    exit(2);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$test = new class('worker') extends TestCase {};
$app = $test->createApplication(); // Replaces ALL DB connections with SQLite :memory: before providers boot.
$app->useStoragePath($root);
$app['config']->set([
    'database.connections.sqlite.database' => $root.'/concurrency.sqlite',
    'cache.stores.recovery_concurrency' => ['driver' => 'file', 'path' => $root.'/shared-cache', 'lock_path' => $root.'/shared-cache'],
    'jwt.cache_store' => 'recovery_concurrency',
    'password_recovery.enabled' => true, 'password_recovery.mailer' => 'array',
]);
DB::purge();
Mail::fake();
touch($root.'/ready-'.$input['worker']);
$deadline = microtime(true) + 30;
while (! is_file($root.'/go')) {
    if (microtime(true) > $deadline) {
        exit(3);
    }
    usleep(10000);
}
$request = Request::create('/api/password/'.$input['action'], 'POST', [], [], [], [
    'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json', 'REMOTE_ADDR' => '192.0.2.90',
], json_encode($input['payload']));
$kernel = $app->make(Kernel::class);
$response = $kernel->handle($request);
$kernel->terminate($request, $response);
echo json_encode(['status' => $response->getStatusCode()]);
