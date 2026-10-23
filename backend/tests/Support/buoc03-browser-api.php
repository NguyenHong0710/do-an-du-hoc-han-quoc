<?php

// Isolated browser bridge. It cannot boot the database connection from .env.
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') exit(1);
require dirname(__DIR__, 2).'/vendor/autoload.php';

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

$fixture = new class('testBridge') extends \Tests\Feature\Buoc03Test {
    public function testBridge(): void {}
    public function bootFixture() {
        $this->setUp();
        // Display names are test fixtures only; no production content is inserted.
        DB::table('loai_giay_to')->where('id', 1)->update(['ten_loai' => 'Học bạ THPT']);
        return $this->app;
    }
};
$app = $fixture->bootFixture();
if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') throw new LogicException('Requires SQLite :memory:.');
$storage = realpath(getenv('BUOC03_TEST_STORAGE') ?: '');
if (! $storage || realpath(dirname($storage)) !== realpath(sys_get_temp_dir()) || ! str_starts_with(basename($storage), 'hp-buoc03-test-')) throw new LogicException('Dedicated test storage required.');
$app['config']->set('filesystems.disks.ho_so_private', ['driver' => 'local', 'root' => $storage.'/private', 'throw' => true]);
Storage::forgetDisk('ho_so_private');
$kernel = $app->make(Kernel::class);
echo json_encode(['ready' => true, 'database' => 'sqlite::memory:']).PHP_EOL;
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    $app['auth']->forgetGuards();
    $app['tymon.jwt']->unsetToken();
    $files = []; $temporary = [];
    foreach ($input['files'] ?? [] as $key => $file) {
        if ($key !== 'file') throw new LogicException('Unexpected file field');
        $path = tempnam($storage.'/uploads', 'file-');
        file_put_contents($path, base64_decode($file['data'], true));
        $temporary[] = $path;
        $files[$key] = new UploadedFile($path, $file['name'], $file['mime'], null, true);
    }
    Request::enableHttpMethodParameterOverride();
    $request = Request::create($input['url'], $input['method'], $input['parameters'] ?? [], [], $files, [
        'HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => isset($input['parameters']) ? 'multipart/form-data' : 'application/json',
        'HTTP_AUTHORIZATION' => $input['authorization'] ?? '', 'REMOTE_ADDR' => '127.0.0.1',
    ], $input['body'] ?? '');
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    foreach ($temporary as $path) @unlink($path);
    echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getContent()], JSON_THROW_ON_ERROR).PHP_EOL;
}
