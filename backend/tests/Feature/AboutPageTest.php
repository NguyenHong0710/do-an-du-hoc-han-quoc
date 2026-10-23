<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use App\Models\NoiDungTrang;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class AboutPageTest extends TestCase
{
    private int $pageId;
    private string $storageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_10_15_000002_create_noi_dung_trang_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        // Create legacy content BEFORE the additive migration.
        $this->pageId = NoiDungTrang::create(['ma_trang' => 'GIOI_THIEU', 'tieu_de' => 'Tiêu đề cũ', 'tom_tat' => null, 'noi_dung' => "Nội dung cũ\n\nĐoạn hai", 'trang_thai' => 'CONG_KHAI'])->id;
        (require database_path('migrations/2026_10_17_000001_add_cau_truc_to_noi_dung_trang_table.php'))->up();
        $this->storageRoot = sys_get_temp_dir().'/hp-about-test-'.bin2hex(random_bytes(8));
        mkdir($this->storageRoot);
        config(['filesystems.disks.public' => ['driver' => 'local', 'root' => $this->storageRoot, 'url' => '/test-images', 'visibility' => 'public', 'throw' => true]]);
        Storage::forgetDisk('public');
        Request::enableHttpMethodParameterOverride();
    }

    protected function tearDown(): void
    {
        NoiDungTrang::flushEventListeners();
        if (isset($this->storageRoot)) {
            $this->assertSame(realpath(sys_get_temp_dir()), realpath(dirname($this->storageRoot)));
            $this->assertStringStartsWith('hp-about-test-', basename($this->storageRoot));
            (new \Illuminate\Filesystem\Filesystem)->deleteDirectory($this->storageRoot);
        }
        parent::tearDown();
    }

    private function headers(string $role = 'ADMIN'): array
    {
        $user = NguoiDung::where('email', strtolower($role).'@about.test')->first();
        if (! $user) {
            $user = new NguoiDung;
            $user->forceFill(['email' => strtolower($role).'@about.test', 'password' => 'IsolatedTest123!', 'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();
        }
        $this->app['auth']->forgetGuards();
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.app('tymon.jwt')->fromUser($user)];
    }

    private function structure(array $blocks = []): array
    {
        return ['phien_ban' => 1, 'mo_dau' => ['anh' => null], 'cac_khoi' => $blocks];
    }

    private function image(): array
    {
        return ['duong_dan' => null, 'mo_ta' => 'Ảnh hình học kiểm thử', 'chu_thich' => 'Chú thích kiểm thử', 'hien_thi' => 'contain'];
    }

    private function png(string $name = 'test.png', int $width = 8): \Illuminate\Http\Testing\File
    {
        // Generate a genuine PNG in memory without GD or any real uploaded asset.
        $chunk = fn ($type, $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
        $png = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, 1, 8, 2, 0, 0, 0))
            .$chunk('IDAT', gzcompress("\0".str_repeat("\x3d\x9b\xd1", $width))).$chunk('IEND', '');
        return UploadedFile::fake()->createWithContent($name, $png);
    }

    private function block(string $id, string $type = 'van_ban', bool $visible = true): array
    {
        return ['id' => $id, 'loai' => $type, 'tieu_de' => '', 'noi_dung' => 'Văn bản kiểm thử', 'hien' => $visible, 'anh' => null, 'cac_the' => []];
    }

    private function upload(array $structure, array $files, array $extra = [])
    {
        $headers = $this->headers();
        return $this->call('POST', '/api/noi-dung/trang/'.$this->pageId, [
            '_method' => 'PUT', 'cau_truc' => json_encode($structure), 'anh_can_tai' => json_encode(array_keys($files)), ...$extra,
        ], [], ['tep_anh' => $files], ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => $headers['Authorization']]);
    }

    public function test_additive_migration_and_legacy_api_preserve_content_and_contact_contract(): void
    {
        $this->getJson('/api/public/noi-dung/GIOI_THIEU')->assertOk()->assertJsonPath('data.cau_truc', null)->assertJsonPath('data.noi_dung', "Nội dung cũ\n\nĐoạn hai");
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['tieu_de' => 'Tiêu đề đổi'], $this->headers())->assertOk();
        $this->assertSame("Nội dung cũ\n\nĐoạn hai", NoiDungTrang::find($this->pageId)->noi_dung);
        $contact = $this->postJson('/api/noi-dung/trang', ['ma_trang' => 'LIEN_HE', 'tieu_de' => 'Liên hệ', 'noi_dung' => 'Liên hệ cũ'], $this->headers())->assertCreated();
        $contact->assertJsonMissingPath('data.cau_truc');
        $this->putJson('/api/noi-dung/trang/'.$contact->json('data.id'), ['cau_truc' => $this->structure()], $this->headers())->assertUnprocessable();
    }

    public function test_flexible_content_unlimited_counts_order_hidden_blocks_and_legacy_updates(): void
    {
        $blocks = [];
        for ($i = 0; $i < 13; $i++) $blocks[] = $this->block('block-'.$i);
        $blocks[0] = [...$this->block('grid', 'luoi_the'), 'cac_the' => array_map(fn ($i) => ['id' => 'card-'.$i, 'noi_dung' => 'Chỉ văn bản'], range(1, 7))];
        $blocks[1]['hien'] = false;
        $blocks[1]['noi_dung'] = 'NỘI DUNG ẨN';
        $blocks[2]['noi_dung'] = '';
        $blocks[2]['tieu_de'] = 'Chỉ tiêu đề';
        $data = $this->structure($blocks);
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['cau_truc' => $data, 'noi_dung' => ''], $this->headers())->assertOk();
        $public = $this->getJson('/api/public/noi-dung/GIOI_THIEU', $this->headers())->assertOk();
        $public->assertJsonCount(12, 'data.cau_truc.cac_khoi')->assertJsonCount(7, 'data.cau_truc.cac_khoi.0.cac_the');
        $this->assertStringNotContainsString('NỘI DUNG ẨN', $public->getContent());
        $this->getJson('/api/noi-dung/trang/'.$this->pageId, $this->headers())->assertJsonCount(13, 'data.cau_truc.cac_khoi');
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['tieu_de' => 'API cũ vẫn cập nhật'], $this->headers())->assertOk()->assertJsonPath('data.cau_truc.cac_khoi.1.hien', false);
        $data['cac_khoi'] = array_reverse($blocks);
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['cau_truc' => $data], $this->headers())->assertOk()->assertJsonPath('data.cau_truc.cac_khoi.0.id', 'block-12');
    }

    public function test_upload_caption_only_title_image_replace_and_remove_preserve_old_files(): void
    {
        $block = [...$this->block('photo', 'anh_noi_dung'), 'noi_dung' => '', 'anh' => $this->image()];
        $grid = [...$this->block('grid', 'luoi_the'), 'noi_dung' => '', 'cac_the' => [['id' => 'card', 'tieu_de' => 'Ảnh và tiêu đề', 'anh' => $this->image()]]];
        $data = $this->structure([$block, $grid]);
        $data['mo_dau']['anh'] = $this->image();
        $result = $this->upload($data, ['mo_dau' => $this->png('intro.png'), 'photo' => $this->png('caption.png'), 'card' => $this->png('card.png')], ['noi_dung' => ''])->assertOk();
        $stored = NoiDungTrang::find($this->pageId)->cau_truc;
        $old = $stored['mo_dau']['anh']['duong_dan'];
        Storage::disk('public')->assertExists($old);
        $result->assertJsonPath('data.cau_truc.cac_khoi.0.anh.chu_thich', 'Chú thích kiểm thử');
        $this->assertStringStartsWith('/test-images/', $result->json('data.cau_truc.mo_dau.anh.url'));
        $this->upload($stored, ['mo_dau' => $this->png('replacement.png')])->assertOk();
        $updated = NoiDungTrang::find($this->pageId)->cau_truc;
        $this->assertNotSame($old, $updated['mo_dau']['anh']['duong_dan']);
        Storage::disk('public')->assertExists($old);
        $updated['mo_dau']['anh'] = null;
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['cau_truc' => $updated], $this->headers())->assertOk()->assertJsonPath('data.cau_truc.mo_dau.anh', null);
        Storage::disk('public')->assertExists($old);
    }

    public function test_rejects_invalid_structure_empty_visible_content_duplicate_ids_and_foreign_paths(): void
    {
        $cases = [[], ['phien_ban' => 99, 'mo_dau' => ['anh' => null], 'cac_khoi' => []], $this->structure([['id' => 'empty', 'loai' => 'van_ban', 'hien' => true]]), $this->structure([$this->block('same'), $this->block('same')])];
        $foreign = $this->structure();
        $foreign['mo_dau']['anh'] = [...$this->image(), 'duong_dan' => 'banners/private.jpg'];
        $cases[] = $foreign;
        foreach ($cases as $case) $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['cau_truc' => $case], $this->headers())->assertUnprocessable();
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['cau_truc' => $this->structure(), 'noi_dung' => ''], $this->headers())->assertUnprocessable();
        $this->assertNull(NoiDungTrang::find($this->pageId)->cau_truc);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_invalid_missing_or_extraneous_uploads_do_not_change_saved_content(): void
    {
        $data = $this->structure();
        $data['mo_dau']['anh'] = $this->image();
        $this->upload($data, ['mo_dau' => UploadedFile::fake()->create('fake.jpg', 1, 'text/plain')])->assertUnprocessable();
        $this->upload($data, ['mo_dau' => $this->png('large.png')->size(4097)])->assertUnprocessable();
        $this->upload($data, ['mo_dau' => $this->png('wide.png', 6001)])->assertUnprocessable();
        $this->upload($data, ['unknown' => $this->png('unknown.png')])->assertUnprocessable();
        $this->upload($data, [], ['anh_can_tai' => '["mo_dau"]'])->assertUnprocessable();
        $data['mo_dau']['anh']['mo_ta'] = '';
        $this->upload($data, ['mo_dau' => $this->png('alt.png')])->assertUnprocessable();
        $this->assertNull(NoiDungTrang::find($this->pageId)->cau_truc);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_save_failure_removes_new_files_and_preserves_legacy_record(): void
    {
        $data = $this->structure(); $data['mo_dau']['anh'] = $this->image();
        NoiDungTrang::saving(fn () => throw new RuntimeException('Simulated isolated database failure'));
        $this->upload($data, ['mo_dau' => $this->png('new.png')])->assertStatus(500);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull(NoiDungTrang::find($this->pageId)->cau_truc);
        $this->assertSame("Nội dung cũ\n\nĐoạn hai", NoiDungTrang::find($this->pageId)->noi_dung);
    }

    public function test_permissions_hidden_page_and_safe_plain_text(): void
    {
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['tieu_de' => 'Blocked'])->assertUnauthorized();
        foreach (['STAFF', 'STUDENT'] as $role) $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['tieu_de' => 'Blocked'], $this->headers($role))->assertForbidden();
        $data = $this->structure([[...$this->block('text'), 'noi_dung' => '<script>alert(1)</script>']]);
        $this->putJson('/api/noi-dung/trang/'.$this->pageId, ['cau_truc' => $data, 'trang_thai' => 'AN'], $this->headers())->assertOk();
        $this->getJson('/api/public/noi-dung/GIOI_THIEU')->assertNotFound();
    }
}
