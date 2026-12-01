<?php

namespace Tests\Feature;

use App\Models\GiayToHoSo;
use App\Models\LichSuGiayTo;
use App\Models\NguoiDung;
use App\Models\PhienBanGiayTo;
use App\Support\KhoiTaoHoSoDuHoc;
use App\Support\XuLyGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use League\Flysystem\UnableToWriteFile;
use LogicException;
use Mockery;
use RuntimeException;
use Tests\Support\DangKyTruongTestCase;
use Tests\Support\GiayToSqliteSchema;
use Tests\Support\TruongSqliteSchema;

class GiayToHoSoTest extends DangKyTruongTestCase
{
    protected GiayToHoSo $doc;

    protected bool $schoolSchema = false;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(XuLyGiayTo::DISK);
        (require database_path('migrations/2026_09_18_000010_create_loai_giay_to_table.php'))->up();
        GiayToSqliteSchema::create($this->schoolSchema);
        TruongSqliteSchema::createCheckedTable('ghi_chu_ho_so', '2026_09_18_000014_create_ghi_chu_ho_so_table.php');
        TruongSqliteSchema::createCheckedTable('giai_doan_ho_so', '2026_09_18_000011_create_giai_doan_ho_so_table.php');
        TruongSqliteSchema::createCheckedTable('tien_do_ho_so', '2026_09_18_000013_create_tien_do_ho_so_table.php');
        foreach (KhoiTaoHoSoDuHoc::CHINH as $index => $code) {
            DB::table('giai_doan_ho_so')->insert(['id' => 100 + $index, 'ma_giai_doan' => $code, 'ten_giai_doan' => $code,
                'thu_tu' => $index + 1, 'cach_xac_dinh' => $index === 2 ? 'TU_BUOC_CON' : 'THU_CONG']);
        }
        foreach (KhoiTaoHoSoDuHoc::CON as $index => $code) {
            DB::table('giai_doan_ho_so')->insert(['id' => 200 + $index, 'ma_giai_doan' => $code, 'ten_giai_doan' => $code,
                'giai_doan_cha_id' => 102, 'thu_tu' => $index + 1, 'cach_xac_dinh' => $index === 0 ? 'TU_GIAY_TO' : 'THU_CONG']);
        }
        for ($i = 1; $i <= 10; $i++) {
            DB::table('loai_giay_to')->insert(['id' => $i, 'ma_loai' => 'DOC'.$i, 'ten_loai' => 'Giấy tờ '.$i]);
            foreach ([$this->file, $this->otherFile] as $file) {
                $file->giayToHoSo()->create(['loai_giay_to_id' => $i, 'ghi_chu' => 'Bí mật đầu mục']);
            }
        }
        foreach (DB::table('giai_doan_ho_so')->get() as $stage) {
            foreach ([$this->file, $this->otherFile] as $file) {
                $file->tienDoHoSo()->create(['giai_doan_ho_so_id' => $stage->id, 'trang_thai' => $stage->cach_xac_dinh === 'THU_CONG' ? 'NOT_STARTED' : null]);
            }
        }
        $this->doc = $this->file->giayToHoSo()->orderBy('id')->firstOrFail();
    }

    private function url(?GiayToHoSo $doc = null): string
    {
        $doc ??= $this->doc;

        return '/ho-so-du-hoc/'.$doc->ho_so_du_hoc_id.'/giay-to/'.$doc->id;
    }

    private function revision(?GiayToHoSo $doc = null): int
    {
        return (int) ($doc ?? $this->doc)->lichSu()->max('id');
    }

    protected function image(string $name = 'scan.png', int $width = 1, int $height = 1): UploadedFile
    {
        // Real image bytes without requiring GD in the test runtime.
        if (in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), ['jpg', 'jpeg'], true)) {
            $bytes = base64_decode('/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0aHBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/2wBDAQkJCQwLDBgNDRgyIRwhMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjIyMjL/wAARCAABAAEDASIAAhEBAxEB/8QAHwAAAQUBAQEBAQEAAAAAAAAAAAECAwQFBgcICQoL/8QAtRAAAgEDAwIEAwUFBAQAAAF9AQIDAAQRBRIhMUEGE1FhByJxFDKBkaEII0KxwRVS0fAkM2JyggkKFhcYGRolJicoKSo0NTY3ODk6Q0RFRkdISUpTVFVWV1hZWmNkZWZnaGlqc3R1dnd4eXqDhIWGh4iJipKTlJWWl5iZmqKjpKWmp6ipqrKztLW2t7i5usLDxMXGx8jJytLT1NXW19jZ2uHi4+Tl5ufo6erx8vP09fb3+Pn6/8QAHwEAAwEBAQEBAQEBAQAAAAAAAAECAwQFBgcICQoL/8QAtREAAgECBAQDBAcFBAQAAQJ3AAECAxEEBSExBhJBUQdhcRMiMoEIFEKRobHBCSMzUvAVYnLRChYkNOEl8RcYGRomJygpKjU2Nzg5OkNERUZHSElKU1RVVldYWVpjZGVmZ2hpanN0dXZ3eHl6goOEhYaHiImKkpOUlZaXmJmaoqOkpaanqKmqsrO0tba3uLm6wsPExcbHyMnK0tPU1dbX2Nna4uPk5ebn6Onq8vP09fb3+Pn6/9oADAMBAAIRAxEAPwD5/ooooA//2Q==');
        } else {
            $chunk = fn ($type, $data) => pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
            $bytes = "\x89PNG\r\n\x1a\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
                .$chunk('IDAT', gzcompress(str_repeat("\0", ($width + 1) * $height))).$chunk('IEND', '');
        }

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function upload(?UploadedFile $file = null, ?NguoiDung $user = null, ?GiayToHoSo $doc = null, ?int $revision = null): TestResponse
    {
        return $this->api('POST', $this->url($doc).'/phien-ban', ['file' => $file ?? $this->image(),
            'phien_ban_cap_nhat' => $revision ?? $this->revision($doc)], $user ?? $this->student);
    }

    private function act(string $action, array $extra = [], ?NguoiDung $user = null): TestResponse
    {
        return $this->api('PATCH', $this->url().'/thao-tac', array_replace(['thao_tac' => $action, 'phien_ban_cap_nhat' => $this->revision()], $extra), $user ?? $this->staff);
    }

    private function review(string $action = 'DUYET', array $extra = []): TestResponse
    {
        return $this->act($action, ['phien_ban_giay_to_id' => $this->doc->fresh()->phien_ban_hien_tai_id, ...$extra]);
    }

    public function test_second_upload_preserves_first_file_and_all_unrelated_data(): void
    {
        $timeline = DB::table('tien_do_ho_so')->get()->toJson();
        $file = $this->file->fresh()->getAttributes();
        $this->upload()->assertCreated()->assertJsonPath('data.trang_thai', 'SUBMITTED')->assertJsonPath('data.phien_ban_hien_tai.so_phien_ban', 1);
        $old = PhienBanGiayTo::firstOrFail();
        $bytes = Storage::disk(XuLyGiayTo::DISK)->get($old->duong_dan_file);
        $this->upload(user: $this->admin)->assertCreated()->assertJsonPath('data.phien_ban_hien_tai.so_phien_ban', 2);
        $this->assertSame($bytes, Storage::disk(XuLyGiayTo::DISK)->get($old->duong_dan_file));
        $this->assertSame(hash('sha256', $bytes), $old->sha256);
        $this->assertSame($file, $this->file->fresh()->getAttributes());
        $this->assertSame($timeline, DB::table('tien_do_ho_so')->get()->toJson());
        $this->assertDatabaseCount('giay_to_ho_so', 20);
        $this->assertDatabaseCount('tien_do_ho_so', 36);
        $this->assertDatabaseCount('phien_ban_giay_to', 2);
        $this->assertDatabaseCount('lich_su_giay_to', 2);
        $this->assertDatabaseCount('dang_ky_truong', 0);
        $this->assertNull($this->doc->fresh()->duong_dan_file);
        $this->assertNull($this->doc->fresh()->ngay_nhan_ban_giay);
        $this->assertSame($bytes, $this->api('GET', $this->url().'/phien-ban/'.$old->id.'/file', [], $this->student)->assertOk()->streamedContent());
    }

    public function test_pdf_jpeg_png_valid_content_is_supported(): void
    {
        foreach ([$this->image('scan.JPG'), $this->image('scan.jpeg'), $this->image(),
            UploadedFile::fake()->createWithContent('scan.pdf', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF")] as $file) {
            $this->upload($file, $this->staff)->assertCreated();
        }
        $this->assertDatabaseCount('phien_ban_giay_to', 4);
    }

    public function test_invalid_type_extension_size_and_dimensions_are_rejected(): void
    {
        foreach ([['scan.pdf', '<html>fake pdf</html>'], ['scan.svg', '<svg xmlns="http://www.w3.org/2000/svg"/>'],
            ['scan.php', '<?php echo 1;'], ['scan.zip', 'PK'.str_repeat('0', 100)], ['scan.html', '<html>hello</html>'],
            ['scan.pdf', ''], ['scan.pdf', "%PDF-1.4\n".str_repeat('x', 10485760)], ['scan.exe', "%PDF-1.4\n%%EOF"]] as [$name, $content]) {
            $this->upload(UploadedFile::fake()->createWithContent($name, $content))->assertUnprocessable();
        }
        $this->upload($this->image('wide.png', 6001, 1))->assertUnprocessable();
        $this->upload($this->image('scan.pdf', 30, 20))->assertUnprocessable();
        $this->upload($this->image('large.png', 5000, 5000))->assertUnprocessable();
        $png = $this->image();
        $this->upload(UploadedFile::fake()->createWithContent('wrong.jpg', file_get_contents($png->getRealPath())))->assertUnprocessable();
        $this->assertDatabaseCount('phien_ban_giay_to', 0);
        $this->assertSame([], Storage::disk(XuLyGiayTo::DISK)->allFiles());
    }

    public function test_review_rejection_supplement_and_version_history(): void
    {
        $this->act('YEU_CAU_BO_SUNG', ['noi_dung' => 'Cần bản scan', 'ghi_chu_noi_bo' => 'Bí mật'])->assertOk();
        $this->upload()->assertCreated();
        $first = $this->doc->fresh()->phien_ban_hien_tai_id;
        $this->act('XU_LY', ['phien_ban_giay_to_id' => $first])->assertOk()->assertJsonPath('data.trang_thai', 'PROCESSING');
        $this->review('TU_CHOI', ['noi_dung' => 'Ảnh bị mờ', 'ghi_chu_noi_bo' => 'Bí mật xử lý'])->assertOk()
            ->assertJsonPath('data.trang_thai', 'NEEDS_SUPPLEMENT')->assertJsonPath('data.phien_ban_hien_tai.ly_do_tu_choi', 'Ảnh bị mờ');
        $this->upload()->assertCreated()->assertJsonPath('data.noi_dung_yeu_cau_bo_sung', null);
        $this->review()->assertOk()->assertJsonPath('data.trang_thai', 'COMPLETED')->assertJsonPath('data.trang_thai_ban_giay', 'CHUA_XAC_NHAN');
        $this->assertSame('TU_CHOI', PhienBanGiayTo::findOrFail($first)->trang_thai_duyet);
        $this->assertSame('Ảnh bị mờ', PhienBanGiayTo::findOrFail($first)->ly_do_tu_choi);
        $this->assertSame(['YEU_CAU_BO_SUNG', 'TAI_LEN', 'XU_LY', 'TU_CHOI', 'TAI_LEN', 'DUYET'], $this->doc->lichSu()->orderBy('id')->pluck('su_kien')->all());
        foreach ($this->doc->lichSu()->get() as $event) {
            $this->assertNotNull($event->nguoi_thuc_hien_id);
            $this->assertNotNull($event->created_at);
        }
        $this->review()->assertConflict();
        $this->act('YEU_CAU_BO_SUNG', ['noi_dung' => 'Cần bản cập nhật'])->assertOk();
        $this->review()->assertConflict();
    }

    public function test_stale_upload_review_and_paper_actions_cannot_overwrite(): void
    {
        $this->upload()->assertCreated();
        $old = $this->doc->fresh()->phien_ban_hien_tai_id;
        $revision = $this->revision();
        $this->upload()->assertCreated();
        $this->review(extra: ['phien_ban_giay_to_id' => $old])->assertConflict();
        $this->review(extra: ['phien_ban_cap_nhat' => $revision])->assertConflict();
        $this->upload(revision: $revision)->assertConflict();
        $this->act('BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN', 'phien_ban_cap_nhat' => $revision])->assertConflict();
        $this->assertCount(2, Storage::disk(XuLyGiayTo::DISK)->allFiles());
        $this->assertDatabaseCount('lich_su_giay_to', 2);
        $this->assertSame('CHO_DUYET', PhienBanGiayTo::findOrFail($old)->trang_thai_duyet);
    }

    public function test_paper_receipt_is_independent_and_correction_requires_reason(): void
    {
        $this->act('BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk()->assertJsonPath('data.trang_thai', 'NOT_SUBMITTED');
        $received = $this->doc->fresh()->ngay_nhan_ban_giay->toISOString();
        $this->upload()->assertCreated()->assertJsonPath('data.trang_thai_ban_giay', 'DA_NHAN');
        $this->review()->assertOk();
        $this->assertSame($received, $this->doc->fresh()->ngay_nhan_ban_giay->toISOString());
        $this->act('BAN_GIAY', ['trang_thai_ban_giay' => 'CHUA_NHAN'])->assertUnprocessable();
        $this->act('BAN_GIAY', ['trang_thai_ban_giay' => 'CHUA_NHAN', 'noi_dung' => 'Đã ghi nhầm'])->assertOk()
            ->assertJsonPath('data.ngay_nhan_ban_giay', null)->assertJsonPath('data.trang_thai', 'COMPLETED');
        $event = $this->doc->lichSu()->latest('id')->first();
        $this->assertSame('DA_NHAN', $event->ban_giay_truoc);
        $this->assertSame($received, $event->ngay_nhan_truoc->toISOString());
        $this->act('BAN_GIAY', ['trang_thai_ban_giay' => 'CHUA_NHAN'])->assertConflict();
    }

    public function test_exemption_keeps_versions_and_cannot_bypass_supplement(): void
    {
        $this->file->update(['chot_giay_to_luc' => now(), 'nguoi_chot_giay_to_id' => $this->admin->id]);
        $this->act('MIEN', ['noi_dung' => 'Không áp dụng'])->assertOk()->assertJsonPath('data.trang_thai', 'NOT_REQUIRED');
        $this->assertNull($this->file->fresh()->chot_giay_to_luc);
        $this->upload()->assertConflict();
        $this->act('BO_MIEN', ['noi_dung' => 'Cần cung cấp'])->assertOk()->assertJsonPath('data.trang_thai', 'NOT_SUBMITTED');
        $this->upload()->assertCreated();
        $this->review()->assertOk();
        $this->act('YEU_CAU_BO_SUNG', ['noi_dung' => 'Cần bản mới'])->assertOk();
        $this->act('MIEN', ['noi_dung' => 'Tạm không yêu cầu'])->assertOk();
        $this->act('BO_MIEN', ['noi_dung' => 'Yêu cầu lại'])->assertOk()->assertJsonPath('data.trang_thai', 'NEEDS_SUPPLEMENT');
        $this->assertDatabaseCount('phien_ban_giay_to', 1);
        $this->assertDatabaseCount('giay_to_ho_so', 20);
    }

    public function test_required_reasons_and_payload_allowlists(): void
    {
        foreach (['YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN'] as $action) {
            foreach ([null, '', '   '] as $reason) {
                $this->act($action, ['noi_dung' => $reason])->assertUnprocessable();
            }
        }
        $this->upload()->assertCreated();
        $this->review('TU_CHOI')->assertUnprocessable();
        $this->review('TU_CHOI', ['noi_dung' => str_repeat('x', 4001)])->assertUnprocessable();
        foreach (['disk', 'duong_dan_file', 'trang_thai', 'nguoi_duyet_id', 'phien_ban_hien_tai_id'] as $field) {
            $this->review(extra: [$field => null])->assertUnprocessable();
        }
        $this->api('POST', $this->url().'/phien-ban', ['file' => $this->image(), 'phien_ban_cap_nhat' => 1, 'ghi_chu_noi_bo' => 'forged'], $this->student)->assertUnprocessable();
        $this->api('POST', $this->url().'/phien-ban', ['file' => $this->image()], $this->student)->assertUnprocessable();
        $this->assertDatabaseCount('phien_ban_giay_to', 1);
    }

    public function test_scope_protects_every_read_upload_action_and_old_file(): void
    {
        $this->upload()->assertCreated();
        $version = $this->doc->fresh()->phien_ban_hien_tai_id;
        $other = $this->otherFile->giayToHoSo()->first();
        foreach ([$this->staff, $this->student] as $user) {
            foreach (['', '/phien-ban', '/lich-su', '/phien-ban/'.$version.'/file'] as $suffix) {
                $this->api('GET', $this->url($other).$suffix, [], $user)->assertNotFound();
            }
            $this->upload(user: $user, doc: $other)->assertNotFound();
        }
        $this->api('PATCH', $this->url($other).'/thao-tac', ['thao_tac' => 'MIEN', 'noi_dung' => 'x', 'phien_ban_cap_nhat' => 0], $this->staff)->assertNotFound();
        $this->act('MIEN', ['noi_dung' => 'x'], $this->student)->assertForbidden();
        $this->api('GET', $this->url($other).'/phien-ban/'.$version.'/file', [], $this->admin)->assertNotFound();
        $this->api('GET', '/ho-so-du-hoc/'.$this->otherFile->id.'/giay-to/'.$this->doc->id, [], $this->admin)->assertNotFound();
        $sameFileOtherDoc = $this->file->giayToHoSo()->whereKeyNot($this->doc->id)->first();
        $this->api('GET', $this->url($sameFileOtherDoc).'/phien-ban/'.$version.'/file', [], $this->student)->assertNotFound();
        $this->file->update(['nhan_vien_id' => null]);
        $this->api('GET', $this->url().'/phien-ban/'.$version.'/file', [], $this->staff)->assertNotFound();
        $this->upload(user: $this->staff)->assertNotFound();
        $this->act('MIEN', ['noi_dung' => 'x'])->assertNotFound();
    }

    public function test_closed_paused_cancelled_files_are_read_only_and_staff_cannot_access(): void
    {
        $this->upload()->assertCreated();
        $version = $this->doc->fresh()->phien_ban_hien_tai_id;
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $status) {
            $this->file->update(['trang_thai' => $status]);
            foreach ([$this->admin, $this->student] as $user) {
                $this->api('GET', $this->url(), [], $user)->assertOk();
                $this->api('GET', $this->url().'/phien-ban/'.$version.'/file', [], $user)->assertOk()->streamedContent();
                $this->upload(user: $user)->assertConflict();
            }
            $this->act('BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'], $this->admin)->assertConflict();
            $this->api('GET', $this->url(), [], $this->staff)->assertNotFound();
            $this->upload(user: $this->staff)->assertNotFound();
        }
        $this->assertDatabaseCount('phien_ban_giay_to', 1);
        $this->assertDatabaseCount('lich_su_giay_to', 1);
    }

    public function test_safe_resources_file_headers_and_authentication(): void
    {
        $this->upload()->assertCreated();
        $version = $this->doc->fresh()->phien_ban_hien_tai_id;
        $this->review('TU_CHOI', ['noi_dung' => 'Ảnh mờ', 'ghi_chu_noi_bo' => 'Bí mật xử lý'])->assertOk();
        foreach ([$this->url(), dirname($this->url()), $this->url().'/phien-ban', $this->url().'/lich-su'] as $path) {
            $r = $this->api('GET', $path, [], $this->student)->assertOk();
            $this->assertDoesNotMatchRegularExpression('/"(?:ghi_chu|ghi_chu_noi_bo|disk|duong_dan_file|sha256|nguoi_thuc_hien_id)"\s*:/', $r->getContent());
            $this->assertStringNotContainsString('Bí mật', json_encode($r->json(), JSON_UNESCAPED_UNICODE));
            $this->api('GET', $path)->assertUnauthorized();
        }
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.noi_dung_yeu_cau_bo_sung', 'Ảnh mờ');
        $path = $this->url().'/phien-ban/'.$version.'/file';
        $response = $this->api('GET', $path.'?xem=1', [], $this->student)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('inline;', $response->headers->get('Content-Disposition'));
        $this->assertNotEmpty($response->streamedContent());
        $this->api('GET', $path)->assertUnauthorized();
        $this->student->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->api('GET', $path, [], $this->student)->assertUnauthorized();
    }

    public function test_database_failure_cleans_only_new_file_and_rolls_back_review(): void
    {
        $this->upload()->assertCreated();
        $before = $this->doc->fresh()->getAttributes();
        $paths = Storage::disk(XuLyGiayTo::DISK)->allFiles();
        foreach (['upload', 'review'] as $action) {
            LichSuGiayTo::created(fn () => throw new RuntimeException('History failed'));
            $this->withoutExceptionHandling();
            try {
                $action === 'upload' ? $this->upload() : $this->review();
                $this->fail('Expected rollback');
            } catch (RuntimeException $exception) {
                $this->assertSame('History failed', $exception->getMessage());
            } finally {
                LichSuGiayTo::flushEventListeners();
                $this->withExceptionHandling();
            }
            $this->assertSame($before, $this->doc->fresh()->getAttributes());
            $this->assertSame($paths, Storage::disk(XuLyGiayTo::DISK)->allFiles());
            $this->assertSame('CHO_DUYET', PhienBanGiayTo::firstOrFail()->trang_thai_duyet);
            $this->assertDatabaseCount('lich_su_giay_to', 1);
            $this->assertDatabaseCount('phien_ban_giay_to', 1);
        }
    }

    public function test_composite_foreign_keys_unique_checks_and_rollback_guards(): void
    {
        $this->upload()->assertCreated();
        $version = $this->doc->fresh()->phien_ban_hien_tai_id;
        $other = $this->otherFile->giayToHoSo()->first();
        foreach ([fn () => DB::table('giay_to_ho_so')->where('id', $other->id)->update(['phien_ban_hien_tai_id' => $version]),
            fn () => DB::table('lich_su_giay_to')->update(['giay_to_ho_so_id' => $other->id]),
            fn () => DB::table('phien_ban_giay_to')->where('id', $version)->delete(),
            fn () => DB::table('giay_to_ho_so')->where('id', $this->doc->id)->update(['trang_thai_ban_giay' => 'DA_NHAN']),
            fn () => DB::table('phien_ban_giay_to')->update(['trang_thai_duyet' => 'TU_CHOI']),
            fn () => $this->file->giayToHoSo()->create(['loai_giay_to_id' => 1])] as $write) {
            try {
                $write();
                $this->fail('Expected constraint violation');
            } catch (QueryException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
        foreach (['000001_create_phien_ban_giay_to_table', '000002_create_lich_su_giay_to_table', '000003_extend_giay_to_ho_so_c1'] as $migration) {
            try {
                (require database_path('migrations/2026_10_11_'.$migration.'.php'))->down();
                $this->fail('Expected guard');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('rollback', $exception->getMessage());
            }
        }
    }

    public function test_no_history_mutation_or_part_a_privilege_expansion(): void
    {
        $this->upload()->assertCreated();
        foreach ([$this->staff, $this->student] as $user) {
            $this->api('GET', '/ho-so-du-hoc/'.$this->file->id, [], $user)->assertForbidden();
            $this->api('PUT', '/ho-so-du-hoc/'.$this->file->id, ['ghi_chu' => 'x'], $user)->assertForbidden();
        }
        $this->api('PUT', $this->url(), ['trang_thai' => 'COMPLETED'], $this->admin)->assertStatus(405);
        $this->api('DELETE', $this->url().'/lich-su', [], $this->admin)->assertStatus(405);
        $this->api('DELETE', $this->url().'/phien-ban', [], $this->admin)->assertStatus(405);
        $this->act('DA_NOP')->assertUnprocessable();
        $this->staff->nhanVien()->update(['trang_thai' => 'NGHI_LAM']);
        $this->upload(user: $this->staff)->assertNotFound();
    }

    public function test_public_revision_supports_real_client_upload_and_stale_conflict(): void
    {
        $revision = $this->api('GET', $this->url(), [], $this->student)->assertOk()->json('data.phien_ban_cap_nhat');
        $this->upload(revision: $revision)->assertCreated();
        $updated = $this->api('GET', $this->url(), [], $this->student)->assertOk()->json('data.phien_ban_cap_nhat');
        $this->assertGreaterThan($revision, $updated);
        $this->api('GET', dirname($this->url()), [], $this->student)->assertOk()->assertJsonPath('data.items.0.phien_ban_cap_nhat', $updated);
        $this->upload(revision: $revision)->assertConflict();
        $this->upload(revision: $updated)->assertCreated();
    }

    public function test_missing_file_cannot_be_approved_invalid_paths_cannot_be_downloaded_and_replacements_preserve_history(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('giay_to_ho_so','duong_dan_file'));
        $this->upload()->assertCreated();
        $version = PhienBanGiayTo::firstOrFail();
        $original = $version->getAttributes();
        Storage::disk(XuLyGiayTo::DISK)->delete($version->duong_dan_file);
        $history = $this->doc->lichSu()->count();
        $this->review()->assertConflict();
        $this->api('GET', $this->url().'/phien-ban/'.$version->id.'/file', [], $this->student)->assertNotFound();
        $this->assertSame($history,$this->doc->lichSu()->count());
        $this->assertSame('CHO_DUYET',$version->fresh()->trang_thai_duyet);
        $this->assertSame($original,$version->fresh()->getAttributes());

        // A replacement appends a version; missing bytes do not authorize overwriting history.
        $this->upload()->assertCreated();
        $current=PhienBanGiayTo::findOrFail($this->doc->fresh()->phien_ban_hien_tai_id);
        $this->assertNotSame($version->id,$current->id);
        $this->assertSame($original,$version->fresh()->getAttributes());
        $this->assertDatabaseCount('phien_ban_giay_to',2);
        $this->api('GET',$this->url(),[],$this->student)->assertOk()->assertJsonPath('data.can_ra_soat_file_cu',false);

        // Simulate corrupted stored metadata in RAM, bypassing the append-only model intentionally.
        Storage::disk(XuLyGiayTo::DISK)->put('legacy/private.pdf','private content');
        DB::table('phien_ban_giay_to')->where('id',$current->id)->update(['duong_dan_file'=>'legacy/private.pdf']);
        $corrupt=$current->fresh()->getAttributes();$history=$this->doc->lichSu()->count();
        // Download rejects a foreign prefix even when a file exists on the private disk.
        foreach([$this->admin,$this->staff,$this->student] as $user)
            $this->api('GET',$this->url().'/phien-ban/'.$current->id.'/file',[],$user)->assertNotFound();
        $this->assertSame($history,$this->doc->lichSu()->count());
        $this->assertSame($corrupt,$current->fresh()->getAttributes());
        $this->upload()->assertCreated();
        $this->assertDatabaseCount('phien_ban_giay_to',3);
        $this->assertSame($original,$version->fresh()->getAttributes());
        $this->assertSame($corrupt,$current->fresh()->getAttributes());
        $this->assertSame('private content',Storage::disk(XuLyGiayTo::DISK)->get('legacy/private.pdf'));
        $this->review()->assertOk();
        $this->api('GET',$this->url().'/phien-ban/'.$this->doc->fresh()->phien_ban_hien_tai_id.'/file',[],$this->student)->assertOk();
    }

    public function test_storage_failure_creates_no_version_and_does_not_expose_private_paths(): void
    {
        $disk = Mockery::mock();
        $disk->shouldReceive('putFileAs')->once()->andThrow(UnableToWriteFile::atLocation('private-secret-path/scan.png'));
        $disk->shouldReceive('delete')->once()->andReturn(true);
        Storage::shouldReceive('disk')->with(XuLyGiayTo::DISK)->andReturn($disk);
        $response = $this->upload()->assertStatus(503);
        $this->assertStringNotContainsString('private-secret-path', $response->getContent());
        $this->assertDatabaseCount('phien_ban_giay_to', 0);
        $this->assertDatabaseCount('lich_su_giay_to', 0);
        $this->assertSame('NOT_SUBMITTED', $this->doc->fresh()->trang_thai);
    }

    public function test_models_prevent_history_deletion_file_overwrite_and_review_overwrite(): void
    {
        $this->upload()->assertCreated();
        $this->review()->assertOk();
        foreach ([fn () => LichSuGiayTo::firstOrFail()->delete(),
            fn () => LichSuGiayTo::firstOrFail()->update(['noi_dung_cong_khai' => 'Overwrite']),
            fn () => PhienBanGiayTo::firstOrFail()->delete(),
            fn () => PhienBanGiayTo::firstOrFail()->update(['duong_dan_file' => 'overwritten.png']),
            fn () => PhienBanGiayTo::firstOrFail()->update(['trang_thai_duyet' => 'TU_CHOI'])] as $mutation) {
            try {
                $mutation();
                $this->fail('Expected append-only protection');
            } catch (LogicException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
        $this->assertDatabaseCount('lich_su_giay_to', 2);
        $this->assertSame('CHAP_NHAN', PhienBanGiayTo::firstOrFail()->trang_thai_duyet);
    }
}
