<?php

// Test-only JSON-lines bridge: the real Laravel HTTP kernel and SQLite :memory:.
// Reuse TestCase's pre-provider database isolation; never boot the normal .env DB.
if (PHP_SAPI !== 'cli' || getenv('APP_ENV') !== 'testing') {
    exit(1);
}

require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\NguoiDung;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

$harness = new class('testBridge') extends TestCase
{
    public function testBridge(): void {}
};
$app = $harness->createApplication();
if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
    throw new LogicException('Browser tests must use SQLite :memory:.');
}
$storage = realpath(getenv('CONTENT_TEST_STORAGE') ?: '');
if (! $storage || realpath(dirname($storage)) !== realpath(sys_get_temp_dir()) || ! str_starts_with(basename($storage), 'hp-content-test-')) {
    throw new LogicException('Content browser tests require a dedicated temporary storage root.');
}
$app['config']->set('filesystems.disks.public', ['driver' => 'local', 'root' => $storage.'/public', 'url' => '/__content_test_image', 'visibility' => 'public', 'throw' => true]);
Storage::forgetDisk('public');
foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000017_create_danh_muc_tin_table.php',
    '2026_09_18_000019_create_dich_vu_table.php', '2026_10_15_000002_create_noi_dung_trang_table.php',
    '2026_10_17_000001_add_cau_truc_to_noi_dung_trang_table.php'] as $file) {
    (require database_path('migrations/'.$file))->up();
}
TruongSqliteSchema::createCheckedTable('tin_tuc', '2026_09_18_000018_create_tin_tuc_table.php');
foreach (['ADMIN', 'STAFF', 'STUDENT'] as $role) {
    $user = new NguoiDung;
    $user->forceFill(['email' => strtolower($role).'@content.test', 'password' => 'ContentTest@123', 'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();
}

$kernel = $app->make(Kernel::class);
echo json_encode(['ready' => true, 'database' => 'sqlite::memory:']).PHP_EOL;
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
    if (isset($input['image'])) {
        $path = $input['image'];
        $allowed = preg_match('~^(?:noi-dung/gioi-thieu|dich-vu(?:/noi-dung)?|tin-tuc(?:/noi-dung)?)/[a-zA-Z0-9]+\.(jpg|jpeg|png|webp)$~', $path) && Storage::disk('public')->exists($path);
        echo json_encode(['status' => $allowed ? 200 : 404, 'mime' => $allowed ? Storage::disk('public')->mimeType($path) : 'text/plain', 'body' => $allowed ? base64_encode(Storage::disk('public')->get($path)) : '']).PHP_EOL;
        continue;
    }
    $app['auth']->forgetGuards();
    $app['tymon.jwt']->unsetToken();
    $files = [];
    $temporary = [];
    foreach ($input['files'] ?? [] as $id => $file) {
        $path = tempnam($storage.'/uploads', 'image-');
        file_put_contents($path, base64_decode($file['data'], true));
        $temporary[] = $path;
        $files['tep_anh'][$id] = new UploadedFile($path, $file['name'], $file['mime'], null, true);
    }
    if (isset($input['newsCover'])) {
        $file = $input['newsCover'];
        $path = tempnam($storage.'/uploads', 'image-');
        file_put_contents($path, base64_decode($file['data'], true));
        $temporary[] = $path;
        $files['tep_dai_dien'] = new UploadedFile($path, $file['name'], $file['mime'], null, true);
    }
    if (isset($input['serviceImage'])) {
        $file = $input['serviceImage'];
        $path = tempnam($storage.'/uploads', 'image-');
        file_put_contents($path, base64_decode($file['data'], true));
        $temporary[] = $path;
        $files['hinh_anh'] = new UploadedFile($path, $file['name'], $file['mime'], null, true);
    }
    Request::enableHttpMethodParameterOverride();
    $request = Request::create($input['url'], $input['method'], $input['parameters'] ?? [], [], $files, [
        'HTTP_ACCEPT' => 'application/json',
        'CONTENT_TYPE' => isset($input['parameters']) ? 'multipart/form-data' : 'application/json',
        'HTTP_AUTHORIZATION' => $input['authorization'] ?? '',
        'REMOTE_ADDR' => '127.0.0.1',
    ], $input['body'] ?? '');
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    foreach ($temporary as $path) @unlink($path);
    echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getContent()], JSON_THROW_ON_ERROR).PHP_EOL;
}
