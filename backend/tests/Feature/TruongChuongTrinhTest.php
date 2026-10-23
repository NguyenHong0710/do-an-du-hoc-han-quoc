<?php

namespace Tests\Feature;

use App\Models\ChuongTrinhTruong;
use App\Models\NguoiDung;
use App\Models\Truong;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class TruongChuongTrinhTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        DB::connection()->getPdo()->sqliteCreateFunction('CHAR_LENGTH', fn ($value) => $value === null ? null : mb_strlen($value), 1);
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php',
            '2026_09_18_000005_create_nhan_vien_table.php', '2026_09_18_000007_create_truong_table.php',
            '2026_10_04_000002_change_truong_dia_chi_to_text.php',
            '2026_10_15_000001_add_ten_tieng_anh_to_truong_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        HocSinhSqliteSchema::create();
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php', true);
        TruongSqliteSchema::createCheckedTable('ho_so_du_hoc', '2026_09_18_000009_create_ho_so_du_hoc_table.php');
        TruongSqliteSchema::createCheckedTable('dang_ky_truong', '2026_10_09_000001_create_dang_ky_truong_table.php');
        DB::table('khu_vuc')->insert(['id' => 1, 'ma_khu_vuc' => 'SEOUL', 'ten_khu_vuc' => 'Seoul']);
        DB::table('he_du_hoc')->insert(['id' => 1, 'ma_he' => 'D2-2', 'ten_he' => 'Đại học']);
        DB::table('nganh_hoc')->insert(['id' => 1, 'ma_nganh' => 'CNTT', 'ten_nganh' => 'Công nghệ thông tin']);
        Truong::create(['ma_truong' => 'T1', 'ten_truong' => 'Trường Seoul', 'khu_vuc_id' => 1]);
        DB::table('he_du_hoc')->insert([
            ['id' => 2, 'ma_he' => 'D4-1', 'ten_he' => 'Hệ tiếng', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 3, 'ma_he' => 'D2-1', 'ten_he' => 'Cao đẳng', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 4, 'ma_he' => 'D2-3', 'ten_he' => 'Thạc sĩ', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 5, 'ma_he' => 'D2', 'ten_he' => 'Hệ cũ', 'trang_thai' => 'NGUNG_HOAT_DONG'],
        ]);
        DB::table('nganh_hoc')->insert([
            ['id' => 2, 'ma_nganh' => 'QTKD', 'ten_nganh' => 'Quản trị kinh doanh', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 3, 'ma_nganh' => 'OLD', 'ten_nganh' => 'Ngành cũ', 'trang_thai' => 'NGUNG_HOAT_DONG'],
        ]);
        ChuongTrinhTruong::create($this->programPayload());
        Storage::fake('public');
    }

    private function account(string $role): NguoiDung
    {
        $account = new NguoiDung;
        $account->forceFill(['email' => $role.'@duhoc.test', 'password' => 'MatKhau@123',
            'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return $account;
    }

    private function token(string $role = 'ADMIN'): string
    {
        return app('tymon.jwt')->fromUser($this->account($role));
    }

    private function programPayload(array $overrides = []): array
    {
        return array_replace(['ma_chuong_trinh' => 'CT1', 'ten_chuong_trinh' => 'Đại học 2027',
            'truong_id' => 1, 'he_du_hoc_id' => 1, 'nganh_hoc_ids' => [],
            'nam_tuyen_sinh' => 2027, 'thang_nhap_hoc' => 3], $overrides);
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    public function test_guest_receives_401_on_all_eight_routes(): void
    {
        foreach (['truong', 'chuong-trinh-truong'] as $resource) {
            foreach ([['GET', ''], ['POST', ''], ['GET', '/1'], ['PUT', '/1']] as [$method, $suffix]) {
                $this->api($method, '/'.$resource.$suffix)->assertUnauthorized()->assertJsonPath('success', false);
            }
        }
    }

    public function test_student_receives_403_on_all_eight_routes(): void
    {
        $token = $this->token('STUDENT');
        foreach (['truong', 'chuong-trinh-truong'] as $resource) {
            foreach ([['GET', ''], ['POST', ''], ['GET', '/1'], ['PUT', '/1']] as [$method, $suffix]) {
                $this->api($method, '/'.$resource.$suffix, [], $token)->assertForbidden()->assertJsonPath('errors', null);
            }
        }
    }

    public function test_staff_can_read_but_cannot_create_or_update(): void
    {
        $token = $this->token('STAFF');
        foreach (['truong', 'chuong-trinh-truong'] as $resource) {
            $this->api('GET', '/'.$resource, [], $token)->assertOk()->assertJsonPath('data.pagination.total', 1);
            $this->api('GET', '/'.$resource.'/1', [], $token)->assertOk()->assertJsonPath('data.id', 1);
            $this->api('POST', '/'.$resource, [], $token)->assertForbidden();
            $this->api('PUT', '/'.$resource.'/1', [], $token)->assertForbidden();
        }
        $this->assertDatabaseCount('truong', 1);
        $this->assertDatabaseCount('chuong_trinh_truong', 1);
    }

    public function test_admin_can_create_update_search_and_read_schools_with_region(): void
    {
        $token = $this->token();
        $response = $this->api('POST', '/truong', ['ma_truong' => 'T2', 'ten_truong' => 'Trường mới',
            'ten_tieng_anh' => 'New School', 'khu_vuc_id' => 1, 'website' => 'https://example.edu',
            'thong_tin_ky_tuc_xa' => 'Có ký túc xá'], $token);
        $response->assertCreated()->assertJsonPath('data.khu_vuc.ten_khu_vuc', 'Seoul')->assertJsonPath('data.trang_thai', 'NHAP')
            ->assertJsonPath('data.ten_tieng_anh', 'New School')->assertJsonPath('data.website', 'https://example.edu');
        $response->assertJsonPath('data.hinh_anh', null)->assertJsonPath('data.hinh_anh_url', null);
        $id = $response->json('data.id');
        $this->api('PUT', '/truong/'.$id, ['ma_truong' => 'T2', 'ten_truong' => 'Tên đã sửa',
            'ten_tieng_anh' => null, 'website' => null], $token)
            ->assertOk()->assertJsonPath('data.ten_truong', 'Tên đã sửa')->assertJsonPath('data.ten_tieng_anh', null)
            ->assertJsonPath('data.website', null);
        $this->api('GET', '/truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.khu_vuc.id', 1);
        $this->api('GET', '/truong?search='.urlencode('đã sửa').'&khu_vuc_id=1&per_page=1', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $id);
        $this->api('GET', '/truong/999', [], $token)->assertNotFound()->assertJsonPath('errors', null);
        $this->api('POST', '/truong', ['ma_truong' => 'T2', 'ten_truong' => 'Trùng', 'khu_vuc_id' => 1], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('ma_truong');
    }

    public function test_school_introduction_round_trips_as_plain_text_independently_of_programs(): void
    {
        $token = $this->token();
        $intro = "Lịch sử và vị trí\r\nThông tin tổng quan\r\n\r\nMôi trường học tập & thế mạnh";
        $created = $this->api('POST', '/truong', ['ma_truong' => 'INTRO', 'ten_truong' => 'Trường giới thiệu',
            'khu_vuc_id' => 1, 'trang_thai' => 'CONG_KHAI', 'gioi_thieu' => $intro], $token)
            ->assertCreated()->assertJsonPath('data.gioi_thieu', $intro);
        $id = $created->json('data.id');
        $this->assertDatabaseHas('truong', ['id' => $id, 'gioi_thieu' => $intro]);
        $this->api('GET', '/truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.gioi_thieu', $intro);
        $updated = "Đoạn giới thiệu đã sửa\nDòng tiếp theo\n\nĐoạn thứ hai";
        $this->api('PUT', '/truong/'.$id, ['gioi_thieu' => $updated], $token)
            ->assertOk()->assertJsonPath('data.gioi_thieu', $updated);
        $this->assertDatabaseHas('truong', ['id' => $id, 'gioi_thieu' => $updated]);
        $this->api('GET', '/truong/'.$id, [], $token)->assertJsonPath('data.gioi_thieu', $updated);
        $this->api('GET', '/public/truong/'.$id)->assertOk()->assertJsonPath('data.gioi_thieu', $updated)
            ->assertJsonCount(0, 'data.chuong_trinh');
        foreach (['', null] as $empty) {
            $this->api('PUT', '/truong/'.$id, ['gioi_thieu' => $empty], $token)->assertOk();
            $this->assertDatabaseHas('truong', ['id' => $id, 'gioi_thieu' => null]);
            $this->api('GET', '/public/truong/'.$id)->assertOk()->assertJsonPath('data.gioi_thieu', null);
        }
    }

    public function test_school_multiline_address_limit_and_website_validation(): void
    {
        $token = $this->token();
        $address = str_repeat('Địa chỉ cơ sở chính; ', 20)."\nCơ sở thứ hai: Địa chỉ khác";
        $created = $this->api('POST', '/truong', ['ma_truong' => 'MULTI', 'ten_truong' => 'Trường nhiều cơ sở',
            'khu_vuc_id' => 1, 'dia_chi' => $address, 'website' => 'https://example.edu'], $token)
            ->assertCreated()->assertJsonPath('data.dia_chi', $address)->assertJsonPath('data.website', 'https://example.edu');
        $id = $created->json('data.id');
        $this->assertDatabaseHas('truong', ['id' => $id, 'dia_chi' => $address, 'website' => 'https://example.edu']);

        // Omitting website keeps the existing value; null explicitly clears it.
        $updatedAddress = str_repeat('A', 4998)."\nB";
        $this->api('PUT', '/truong/'.$id, ['dia_chi' => $updatedAddress], $token)
            ->assertOk()->assertJsonPath('data.dia_chi', $updatedAddress)->assertJsonPath('data.website', 'https://example.edu');
        $this->api('GET', '/truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.dia_chi', $updatedAddress);
        $this->assertDatabaseHas('truong', ['id' => $id, 'dia_chi' => $updatedAddress, 'website' => 'https://example.edu']);
        $this->api('PUT', '/truong/'.$id, ['website' => null], $token)
            ->assertOk()->assertJsonPath('data.website', null);
        $this->api('PUT', '/truong/'.$id, ['website' => 'ftp://example.edu'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('website');
        $this->api('PUT', '/truong/'.$id, ['website' => 'not a URL'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('website');
        $this->api('PUT', '/truong/'.$id, ['dia_chi' => str_repeat('A', 5001)], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('dia_chi');
        $this->assertDatabaseHas('truong', ['id' => $id, 'dia_chi' => $updatedAddress]);
    }

    public function test_address_migration_preserves_data_and_refuses_unsafe_rollback(): void
    {
        $migration = require database_path('migrations/2026_10_04_000002_change_truong_dia_chi_to_text.php');
        $school = Truong::findOrFail(1);
        $school->update(['dia_chi' => str_repeat('Đ', 256)."\nCơ sở khác"]);
        $before = $school->fresh()->getAttributes();
        try {
            $migration->down();
            $this->fail('Rollback must refuse addresses longer than 255 characters.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('địa chỉ dài hơn 255 ký tự', $exception->getMessage());
        }
        $this->assertSame($before, $school->fresh()->getAttributes());
        $this->assertSame('text', Schema::getColumnType('truong', 'dia_chi'));

        $school->update(['dia_chi' => str_repeat('Đ', 253)."\nB"]);
        Truong::create(['ma_truong' => 'NULL_ADDRESS', 'ten_truong' => 'Chưa nhập địa chỉ', 'khu_vuc_id' => 1]);
        $before = DB::table('truong')->orderBy('id')->get()->toJson();
        $migration->down();
        $this->assertSame($before, DB::table('truong')->orderBy('id')->get()->toJson());
        $migration->up();
        $this->assertSame('text', Schema::getColumnType('truong', 'dia_chi'));
        $this->assertTrue(collect(Schema::getColumns('truong'))->firstWhere('name', 'dia_chi')['nullable']);
        $this->assertSame($before, DB::table('truong')->orderBy('id')->get()->toJson());
    }

    public function test_english_name_migration_refuses_data_loss_on_rollback(): void
    {
        $migration = require database_path('migrations/2026_10_15_000001_add_ten_tieng_anh_to_truong_table.php');
        DB::table('truong')->where('id', 1)->update(['ten_tieng_anh' => 'Existing English Name']);
        $before = DB::table('truong')->orderBy('id')->get()->toJson();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Không thể rollback ten_tieng_anh');
        try {
            $migration->down();
        } finally {
            $this->assertSame($before, DB::table('truong')->orderBy('id')->get()->toJson());
            $this->assertTrue(Schema::hasColumn('truong', 'ten_tieng_anh'));
        }
    }

    public function test_english_name_migration_can_rollback_only_when_empty_and_restore_schema(): void
    {
        $migration = require database_path('migrations/2026_10_15_000001_add_ten_tieng_anh_to_truong_table.php');
        $migration->down();
        $this->assertFalse(Schema::hasColumn('truong', 'ten_tieng_anh'));

        $migration->up();
        $this->assertTrue(Schema::hasColumn('truong', 'ten_tieng_anh'));
        $this->assertDatabaseHas('truong', ['id' => 1, 'ten_tieng_anh' => null]);
    }

    public function test_region_catalog_permissions_and_safe_fields_include_inactive_regions(): void
    {
        DB::table('khu_vuc')->insert(['id' => 2, 'ma_khu_vuc' => 'OLD', 'ten_khu_vuc' => 'Khu vực cũ', 'trang_thai' => 'NGUNG_HOAT_DONG']);
        $studentToken = $this->token('STUDENT');
        foreach ([['GET', ''], ['GET', '/1'], ['POST', ''], ['PUT', '/1']] as [$method, $suffix]) {
            $this->api($method, '/khu-vuc'.$suffix)->assertUnauthorized();
            $this->api($method, '/khu-vuc'.$suffix, [], $studentToken)->assertForbidden();
        }
        foreach (['ADMIN', 'STAFF'] as $role) {
            $token = $this->token($role);
            $response = $this->api('GET', '/khu-vuc', [], $token)->assertOk()->assertJsonCount(2, 'data.items');
            $this->assertSame(['id', 'ma_khu_vuc', 'ten_khu_vuc', 'trang_thai'], array_keys($response->json('data.items.0')));
            $response->assertJsonFragment(['ma_khu_vuc' => 'OLD', 'trang_thai' => 'NGUNG_HOAT_DONG']);
            $this->api('GET', '/khu-vuc/2', [], $token)->assertOk()->assertJsonPath('data.trang_thai', 'NGUNG_HOAT_DONG');
            if ($role === 'STAFF') {
                $this->api('POST', '/khu-vuc', ['ma_khu_vuc' => 'NEW', 'ten_khu_vuc' => 'Mới'], $token)->assertForbidden();
                $this->api('PUT', '/khu-vuc/1', ['trang_thai' => 'NGUNG_HOAT_DONG'], $token)->assertForbidden();
            }
        }
        $this->assertDatabaseCount('khu_vuc', 2);
        $this->assertDatabaseHas('khu_vuc', ['id' => 1, 'trang_thai' => 'HOAT_DONG']);
    }

    public function test_admin_manages_regions_without_losing_school_or_student_links(): void
    {
        $token = $this->token();
        $created = $this->api('POST', '/khu-vuc', ['ma_khu_vuc' => '  busan  ', 'ten_khu_vuc' => '  Busan  '], $token)
            ->assertCreated()->assertJsonPath('data.ma_khu_vuc', 'BUSAN')->assertJsonPath('data.ten_khu_vuc', 'Busan')
            ->assertJsonPath('data.trang_thai', 'HOAT_DONG');
        $id = $created->json('data.id');
        $this->assertDatabaseHas('khu_vuc', ['id' => $id, 'ma_khu_vuc' => 'BUSAN', 'ten_khu_vuc' => 'Busan']);
        $this->api('PUT', '/khu-vuc/'.$id, ['ma_khu_vuc' => ' busan ', 'ten_khu_vuc' => ' Busan '], $token)->assertOk();
        $this->api('PUT', '/khu-vuc/'.$id, ['ten_khu_vuc' => '  Tên đã sửa  '], $token)
            ->assertOk()->assertJsonPath('data.ten_khu_vuc', 'Tên đã sửa')->assertJsonPath('data.ma_khu_vuc', 'BUSAN');

        $student = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Test', 'khu_vuc_mong_muon_id' => 1]);
        $this->api('PUT', '/khu-vuc/1', ['trang_thai' => 'NGUNG_HOAT_DONG'], $token)
            ->assertOk()->assertJsonPath('data.trang_thai', 'NGUNG_HOAT_DONG')->assertJsonPath('data.ma_khu_vuc', 'SEOUL');
        $this->assertDatabaseHas('truong', ['id' => 1, 'khu_vuc_id' => 1]);
        $this->assertDatabaseHas('hoc_sinh', ['id' => $student->id, 'khu_vuc_mong_muon_id' => 1]);
        $this->api('GET', '/khu-vuc', [], $token)->assertOk()->assertJsonFragment(['id' => 1, 'ma_khu_vuc' => 'SEOUL', 'ten_khu_vuc' => 'Seoul', 'trang_thai' => 'NGUNG_HOAT_DONG']);
        $this->api('PUT', '/truong/1', ['ten_truong' => 'Tên mới', 'khu_vuc_id' => 1], $token)
            ->assertOk()->assertJsonPath('data.khu_vuc.id', 1);
        $this->api('PUT', '/khu-vuc/1', ['trang_thai' => 'HOAT_DONG'], $token)->assertOk();
        $this->api('GET', '/khu-vuc/999', [], $token)->assertNotFound();
        $this->api('PUT', '/khu-vuc/999', ['ten_khu_vuc' => 'Không tồn tại'], $token)->assertNotFound();
        $this->api('DELETE', '/khu-vuc/1', [], $token)->assertStatus(405);
        $this->assertDatabaseCount('khu_vuc', 2);
    }

    public function test_region_validation_rejects_duplicates_invalid_status_and_schema_limits(): void
    {
        $token = $this->token();
        $this->api('POST', '/khu-vuc', [], $token)->assertUnprocessable()->assertJsonValidationErrors(['ma_khu_vuc', 'ten_khu_vuc']);
        $this->api('POST', '/khu-vuc', ['ma_khu_vuc' => ' seoul ', 'ten_khu_vuc' => ' Seoul '], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['ma_khu_vuc', 'ten_khu_vuc']);
        DB::table('khu_vuc')->insert(['id' => 2, 'ma_khu_vuc' => 'OTHER', 'ten_khu_vuc' => 'Khác']);
        $this->api('PUT', '/khu-vuc/2', ['ma_khu_vuc' => ' seoul ', 'ten_khu_vuc' => ' Seoul '], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['ma_khu_vuc', 'ten_khu_vuc']);
        foreach ([['ma_khu_vuc' => str_repeat('A', 31), 'ten_khu_vuc' => str_repeat('B', 151)],
            ['ma_khu_vuc' => '   ', 'ten_khu_vuc' => '   '], ['trang_thai' => 'INVALID'], ['trang_thai' => null]] as $invalid) {
            $this->api('PUT', '/khu-vuc/2', $invalid, $token)->assertUnprocessable()->assertJsonValidationErrors(array_keys($invalid));
        }
        $this->api('POST', '/khu-vuc', ['ma_khu_vuc' => 'NEW', 'ten_khu_vuc' => 'Mới', 'trang_thai' => 'INVALID'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('trang_thai');
        $this->assertDatabaseCount('khu_vuc', 2);
        $this->assertDatabaseHas('khu_vuc', ['id' => 2, 'ma_khu_vuc' => 'OTHER', 'ten_khu_vuc' => 'Khác', 'trang_thai' => 'HOAT_DONG']);
    }

    public function test_school_search_and_status_region_filters_combine_without_leaking_other_matches(): void
    {
        $token = $this->token();
        DB::table('khu_vuc')->insert(['id' => 2, 'ma_khu_vuc' => 'BUSAN', 'ten_khu_vuc' => 'Busan']);
        $school = Truong::create(['ma_truong' => 'FIND%_CODE', 'ten_truong' => 'Tên riêng', 'ten_tieng_han' => '한국학교', 'khu_vuc_id' => 1, 'trang_thai' => 'CONG_KHAI']);
        Truong::create(['ma_truong' => 'FIND_OTHER', 'ten_truong' => 'Trường khác', 'ten_tieng_han' => '한국학교', 'khu_vuc_id' => 2, 'trang_thai' => 'AN']);
        foreach (['FIND', 'Tên riêng', '한국학교', '%_'] as $search) {
            $this->api('GET', '/truong?'.http_build_query(['search' => $search, 'khu_vuc_id' => 1, 'trang_thai' => 'CONG_KHAI']), [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $school->id);
        }
        foreach (['NHAP', 'CONG_KHAI', 'AN'] as $status) {
            $this->api('GET', '/truong?trang_thai='.$status, [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.trang_thai', $status);
        }
        $this->api('GET', '/truong', [], $token)->assertOk()->assertJsonPath('data.pagination.total', 3);
        $this->api('GET', '/truong?trang_thai=INVALID', [], $token)->assertUnprocessable()->assertJsonValidationErrors('trang_thai');
    }

    private function schoolImage(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('school.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=',
        ));
    }

    public function test_school_multipart_upload_keeps_old_images_and_rejects_invalid_uploads(): void
    {
        $token = $this->token();
        $created = $this->withToken($token)->withHeader('Accept', 'application/json')->post('/api/truong', [
            'ma_truong' => 'PHOTO', 'ten_truong' => 'Trường có ảnh', 'khu_vuc_id' => 1, 'hinh_anh' => $this->schoolImage(),
        ])->assertCreated();
        $id = $created->json('data.id');
        $oldPath = $created->json('data.hinh_anh');
        $this->assertStringStartsWith('truong/', $oldPath);
        $created->assertJsonPath('data.hinh_anh_url', Storage::disk('public')->url($oldPath));
        $this->assertDatabaseHas('truong', ['id' => $id, 'hinh_anh' => $oldPath]);
        Storage::disk('public')->assertExists($oldPath);
        $this->api('PUT', '/truong/'.$id, ['ten_truong' => 'Đổi tên'], $token)->assertOk()->assertJsonPath('data.hinh_anh', $oldPath);
        $this->api('PUT', '/truong/'.$id, ['hinh_anh' => null, 'trang_thai' => 'AN'], $token)->assertOk()->assertJsonPath('data.hinh_anh', $oldPath);
        foreach (['truong/arbitrary.png', UploadedFile::fake()->createWithContent('fake.png', 'not an image'),
            UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'), $this->schoolImage()->size(4097)] as $invalid) {
            $this->api('PUT', '/truong/'.$id, ['hinh_anh' => $invalid], $token)->assertUnprocessable()->assertJsonValidationErrors('hinh_anh');
        }
        $this->assertCount(1, Storage::disk('public')->allFiles());
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $updated = $this->withToken($token)->withHeader('Accept', 'application/json')
            ->post('/api/truong/'.$id, ['_method' => 'PUT', 'hinh_anh' => $this->schoolImage()])->assertOk();
        $newPath = $updated->json('data.hinh_anh');
        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertExists([$oldPath, $newPath]);
        $this->api('GET', '/truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.hinh_anh_url', Storage::disk('public')->url($newPath));
    }

    public function test_failed_school_save_cleans_only_the_new_upload(): void
    {
        $token = $this->token();
        $school = Truong::findOrFail(1);
        $school->update(['hinh_anh' => 'truong/original.png']);
        Storage::disk('public')->put('truong/original.png', 'keep');
        Storage::disk('public')->put('truong/unrelated.png', 'keep');
        $files = Storage::disk('public')->allFiles();
        Truong::updating(function () {
            throw new RuntimeException('Simulated school save failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->api('PUT', '/truong/1', ['hinh_anh' => $this->schoolImage()], $token);
            $this->fail('Expected save failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated school save failure', $exception->getMessage());
        } finally {
            Truong::flushEventListeners();
        }
        $this->assertSame($files, Storage::disk('public')->allFiles());
        $this->assertSame('truong/original.png', $school->fresh()->hinh_anh);
    }

    public function test_admin_manages_program_fields_and_receives_related_names(): void
    {
        $token = $this->token();
        $payload = $this->programPayload(['ma_chuong_trinh' => 'CT2', 'thang_nhap_hoc' => 9, 'nganh_hoc_ids' => [1],
            'gpa_toi_thieu' => 6.5, 'thang_diem_gpa' => 10, 'topik_toi_thieu' => 0,
            'nam_tot_nghiep_tu' => 2020, 'nam_tot_nghiep_den' => 2026, 'khoang_trong_toi_da' => 36,
            'hoc_phi_tu' => 5000000, 'hoc_phi_den' => 5000000, 'don_vi_tien' => 'krw', 'chu_ky_hoc_phi' => 'NAM',
            'thong_tin_hoc_bong' => 'Theo xét tuyển', 'ngay_mo_don' => '2026-10-01', 'han_nop_ho_so' => '2026-12-01',
            'dieu_kien_khac' => 'Phỏng vấn', 'can_danh_gia_thu_cong' => true, 'da_xac_minh_day_du' => true,
            'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-09-19', 'trang_thai' => 'CONG_KHAI']);
        $response = $this->api('POST', '/chuong-trinh-truong', $payload, $token);
        $response->assertCreated()->assertJsonPath('data.hoc_phi_tu', '5000000.00')->assertJsonPath('data.don_vi_tien', 'KRW')
            ->assertJsonPath('data.nganh_hoc.0.ten_nganh', 'Công nghệ thông tin')->assertJsonPath('data.he_du_hoc.ten_he', 'Đại học')
            ->assertJsonPath('data.truong.ten_truong', 'Trường Seoul')->assertJsonPath('data.topik_toi_thieu', 0);
        $id = $response->json('data.id');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['ma_chuong_trinh' => 'CT2', 'thong_tin_hoc_bong' => 'Cập nhật'], $token)
            ->assertOk()->assertJsonPath('data.thong_tin_hoc_bong', 'Cập nhật');
        $this->api('GET', '/chuong-trinh-truong/'.$id, [], $token)->assertOk()->assertJsonPath('data.han_nop_ho_so', '2026-12-01');
        $this->api('GET', '/chuong-trinh-truong?truong_id=1&nganh_hoc_id=1&per_page=1', [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->api('GET', '/chuong-trinh-truong/999', [], $token)->assertNotFound();
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['gpa_toi_thieu' => 7], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('da_xac_minh_day_du');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['gpa_toi_thieu' => 7, 'da_xac_minh_day_du' => false], $token)
            ->assertOk()->assertJsonPath('data.da_xac_minh_day_du', false);
    }

    public function test_invalid_foreign_keys_and_cross_field_constraints_return_422(): void
    {
        $token = $this->token();
        $this->api('POST', '/truong', ['ma_truong' => 'BAD', 'ten_truong' => 'Bad', 'khu_vuc_id' => 999], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('khu_vuc_id');
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload([
            'ma_chuong_trinh' => 'BAD', 'truong_id' => 999, 'he_du_hoc_id' => 999, 'nganh_hoc_ids' => [999],
            'thang_nhap_hoc' => 13, 'topik_toi_thieu' => 7, 'trang_thai' => 'INVALID',
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors(['truong_id', 'he_du_hoc_id', 'nganh_hoc_ids.0', 'thang_nhap_hoc', 'topik_toi_thieu', 'trang_thai']);
        foreach ([
            [['gpa_toi_thieu' => 8], 'gpa_toi_thieu'],
            [['hoc_phi_tu' => 100], 'hoc_phi_tu'],
            [['nam_tot_nghiep_tu' => 2026, 'nam_tot_nghiep_den' => 2020], 'nam_tot_nghiep_den'],
            [['ngay_mo_don' => '2026-12-01', 'han_nop_ho_so' => '2026-10-01'], 'han_nop_ho_so'],
            [['da_xac_minh_day_du' => true], 'nguon_du_lieu'],
        ] as [$input, $field]) {
            $this->api('PUT', '/chuong-trinh-truong/1', $input, $token)->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->api('PUT', '/chuong-trinh-truong/1', ['gpa_toi_thieu' => 8, 'thang_diem_gpa' => 10], $token)->assertOk();
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_diem_gpa' => 4], $token)->assertUnprocessable();
        $this->assertSame('10.00', ChuongTrinhTruong::find(1)->thang_diem_gpa);
        $this->api('PUT', '/chuong-trinh-truong/1', ['dieu_kien_khac' => 'Phỏng vấn', 'can_danh_gia_thu_cong' => false], $token)
            ->assertOk()->assertJsonPath('data.can_danh_gia_thu_cong', true);
    }

    public function test_new_intake_identity_ignores_industries_and_includes_hidden_programs(): void
    {
        $token = $this->token();
        ChuongTrinhTruong::find(1)->update(['trang_thai' => 'AN']);
        foreach ([[], [1], [1, 2]] as $ids) {
            $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'OTHER', 'nganh_hoc_ids' => $ids]), $token)
                ->assertUnprocessable()->assertJsonValidationErrors('truong_id');
        }
        $created = $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'CT2', 'thang_nhap_hoc' => 9, 'nganh_hoc_ids' => [1]]), $token)->assertCreated();
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['thang_nhap_hoc' => 9]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('truong_id');
        $this->api('PUT', '/chuong-trinh-truong/'.$created->json('data.id'), ['thang_nhap_hoc' => 3], $token)->assertUnprocessable();
        $this->api('PUT', '/chuong-trinh-truong/1', ['ma_chuong_trinh' => 'CT1'], $token)->assertOk();
        $this->assertDatabaseCount('chuong_trinh_truong', 2);
    }

    public function test_used_program_identity_is_protected_but_unused_program_can_move_school(): void
    {
        $token = $this->token();
        $student = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Test']);
        // Test-only reference; no application CRUD is implemented in Stage 3J.
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'HS1', 'hoc_sinh_id' => $student->id,
            'chuong_trinh_truong_id' => 1, 'ngay_bat_dau' => '2026-09-19']);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_nhap_hoc' => 9], $token)->assertUnprocessable();
        $this->api('PUT', '/chuong-trinh-truong/1', ['ten_chuong_trinh' => 'Tên cập nhật'], $token)->assertOk();
        $this->assertDatabaseHas('chuong_trinh_truong', ['id' => 1, 'ma_chuong_trinh' => 'CT1', 'ten_chuong_trinh' => 'Đại học 2027']);
        Truong::create(['ma_truong' => 'T2', 'ten_truong' => 'Trường 2', 'khu_vuc_id' => 1]);
        $response = $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'CT2', 'thang_nhap_hoc' => 9]), $token);
        $response->assertCreated();
        $this->api('PUT', '/chuong-trinh-truong/'.$response->json('data.id'), ['truong_id' => 2], $token)
            ->assertOk()->assertJsonPath('data.truong.ten_truong', 'Trường 2');
        $this->assertSame(3, ChuongTrinhTruong::find(1)->thang_nhap_hoc);
    }

    public function test_industry_lists_support_each_system_and_partial_updates(): void
    {
        $token = $this->token();
        foreach ([1, 3, 4] as $system) {
            $created = $this->api('POST', '/chuong-trinh-truong', $this->programPayload([
                'ma_chuong_trinh' => 'MULTI'.$system, 'he_du_hoc_id' => $system, 'thang_nhap_hoc' => 9,
                'nganh_hoc_ids' => [2, 1],
            ]), $token)->assertCreated()->assertJsonPath('data.nganh_hoc_ids', [1, 2])->assertJsonCount(2, 'data.nganh_hoc');
            $id = $created->json('data.id');
            $this->api('PUT', '/chuong-trinh-truong/'.$id, ['ten_chuong_trinh' => 'Đổi tên'], $token)
                ->assertOk()->assertJsonPath('data.nganh_hoc_ids', [1, 2]);
            $this->api('PUT', '/chuong-trinh-truong/'.$id, ['nganh_hoc_ids' => [2]], $token)
                ->assertOk()->assertJsonPath('data.nganh_hoc_ids', [2]);
            $this->api('GET', '/chuong-trinh-truong?nganh_hoc_id=2&he_du_hoc_id='.$system, [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $id);
            $this->api('PUT', '/chuong-trinh-truong/'.$id, ['nganh_hoc_ids' => []], $token)
                ->assertOk()->assertJsonPath('data.nganh_hoc_ids', []);
            $this->api('GET', '/chuong-trinh-truong?nganh_hoc_id=2&he_du_hoc_id='.$system, [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        $d4 = $this->programPayload(['ma_chuong_trinh' => 'D4', 'he_du_hoc_id' => 2]);
        $this->api('POST', '/chuong-trinh-truong', array_replace($d4, ['nganh_hoc_ids' => [1]]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('nganh_hoc_ids');
        $this->api('POST', '/chuong-trinh-truong', $d4, $token)->assertCreated()->assertJsonPath('data.nganh_hoc_ids', []);
        $this->api('PUT', '/chuong-trinh-truong/1', ['nganh_hoc_ids' => [1, 1]], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('nganh_hoc_ids.0');
        $this->api('PUT', '/chuong-trinh-truong/1', ['nganh_hoc_ids' => [1]], $token)->assertOk();
        $this->api('PUT', '/chuong-trinh-truong/1', ['he_du_hoc_id' => 2, 'thang_nhap_hoc' => 6], $token)->assertUnprocessable();
        $this->assertDatabaseHas('chuong_trinh_nganh', ['chuong_trinh_truong_id' => 1, 'nganh_hoc_id' => 1]);
    }

    public function test_inactive_catalog_entries_can_be_retained_but_not_newly_selected(): void
    {
        $token = $this->token();
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload(['ma_chuong_trinh' => 'OLD', 'he_du_hoc_id' => 5]), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('he_du_hoc_id');
        $this->api('PUT', '/chuong-trinh-truong/1', ['he_du_hoc_id' => 5], $token)->assertUnprocessable();
        $this->api('PUT', '/chuong-trinh-truong/1', ['nganh_hoc_ids' => [3]], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('nganh_hoc_ids');
        // Simulate references created before the catalog entries were retired.
        DB::table('chuong_trinh_truong')->where('id', 1)->update(['he_du_hoc_id' => 5]);
        ChuongTrinhTruong::find(1)->nganhHoc()->attach(3);
        $this->api('GET', '/chuong-trinh-truong/1', [], $token)->assertOk()->assertJsonPath('data.nganh_hoc_ids', [3]);
        $this->api('PUT', '/chuong-trinh-truong/1', ['ten_chuong_trinh' => 'Giữ dữ liệu cũ', 'he_du_hoc_id' => 5, 'nganh_hoc_ids' => [3, 1]], $token)
            ->assertOk()->assertJsonPath('data.nganh_hoc_ids', [1, 3]);
        $this->api('PUT', '/chuong-trinh-truong/1', ['nganh_hoc_ids' => []], $token)->assertOk();
        $this->api('PUT', '/chuong-trinh-truong/1', ['nganh_hoc_ids' => [3]], $token)->assertUnprocessable();
    }

    public function test_fee_ranges_zero_and_gpa_pairs_keep_unknown_values_explicit(): void
    {
        $token = $this->token();
        foreach ([[100, 200], [100, null], [null, 200], [0, 0], [null, null]] as [$from, $to]) {
            $hasFee = $from !== null || $to !== null;
            $this->api('PUT', '/chuong-trinh-truong/1', ['hoc_phi_tu' => $from, 'hoc_phi_den' => $to,
                'don_vi_tien' => $hasFee ? 'KRW' : null, 'chu_ky_hoc_phi' => $hasFee ? 'NAM' : null], $token)
                ->assertOk()->assertJsonPath('data.hoc_phi_tu', $from === null ? null : number_format($from, 2, '.', ''))
                ->assertJsonPath('data.hoc_phi_den', $to === null ? null : number_format($to, 2, '.', ''));
            $this->assertDatabaseHas('chuong_trinh_truong', ['id' => 1, 'hoc_phi_tu' => $from, 'hoc_phi_den' => $to]);
        }
        foreach ([['hoc_phi_tu' => 2, 'hoc_phi_den' => 1, 'don_vi_tien' => 'KRW', 'chu_ky_hoc_phi' => 'NAM'],
            ['hoc_phi_tu' => 0], ['hoc_phi_den' => 0, 'don_vi_tien' => 'KRW'], ['hoc_phi_tu' => 0, 'chu_ky_hoc_phi' => 'NAM'],
            ['don_vi_tien' => 'KRW'], ['chu_ky_hoc_phi' => 'NAM'],
            ['hoc_phi_tu' => -1, 'don_vi_tien' => 'KRW', 'chu_ky_hoc_phi' => 'NAM'],
            ['gpa_toi_thieu' => 0], ['thang_diem_gpa' => 10], ['gpa_toi_thieu' => 5, 'thang_diem_gpa' => 4]] as $invalid) {
            $this->api('PUT', '/chuong-trinh-truong/1', $invalid, $token)->assertUnprocessable();
        }
        $this->api('PUT', '/chuong-trinh-truong/1', ['gpa_toi_thieu' => 0, 'thang_diem_gpa' => 10, 'topik_toi_thieu' => 0], $token)
            ->assertOk()->assertJsonPath('data.gpa_toi_thieu', '0.00')->assertJsonPath('data.topik_toi_thieu', 0);
    }

    public function test_publication_and_reverification_apply_to_industries_and_fee_ranges(): void
    {
        $token = $this->token();
        $this->api('PUT', '/chuong-trinh-truong/1', ['trang_thai' => 'CONG_KHAI'], $token)
            ->assertOk()->assertJsonPath('data.nguon_du_lieu', null)->assertJsonPath('data.ngay_xac_minh', null)
            ->assertJsonPath('data.da_xac_minh_day_du', false)->assertJsonPath('data.topik_toi_thieu', null);
        $this->api('PUT', '/chuong-trinh-truong/1', ['da_xac_minh_day_du' => true], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['nguon_du_lieu', 'ngay_xac_minh']);
        $verify = ['da_xac_minh_day_du' => true, 'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-10-05'];
        $this->api('PUT', '/chuong-trinh-truong/1', $verify, $token)->assertOk()->assertJsonPath('data.topik_toi_thieu', null);
        foreach ([['nganh_hoc_ids' => [1, 2]], ['hoc_phi_tu' => 0, 'don_vi_tien' => 'KRW', 'chu_ky_hoc_phi' => 'NAM']] as $change) {
            $this->api('PUT', '/chuong-trinh-truong/1', $change, $token)->assertUnprocessable()->assertJsonValidationErrors('da_xac_minh_day_du');
            $this->api('PUT', '/chuong-trinh-truong/1', $change + $verify, $token)->assertOk()->assertJsonPath('data.da_xac_minh_day_du', true);
        }
        $this->api('PUT', '/chuong-trinh-truong/1', ['nganh_hoc_ids' => [], 'da_xac_minh_day_du' => false], $token)
            ->assertOk()->assertJsonPath('data.da_xac_minh_day_du', false);
    }

    public function test_pivot_failure_rolls_back_program_and_industry_changes_together(): void
    {
        $token = $this->token();
        $program = ChuongTrinhTruong::find(1);
        $program->nganhHoc()->attach(1);
        $before = $program->getAttributes();
        DB::statement("CREATE TRIGGER reject_test_industry BEFORE INSERT ON chuong_trinh_nganh BEGIN SELECT RAISE(ABORT, 'Simulated pivot failure'); END");
        $this->withoutExceptionHandling();
        try {
            $this->api('PUT', '/chuong-trinh-truong/1', ['ten_chuong_trinh' => 'Không được lưu', 'nganh_hoc_ids' => [2]], $token);
            $this->fail('Expected pivot write failure.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('Simulated pivot failure', $exception->getMessage());
        }
        $this->assertSame($before, $program->fresh()->getAttributes());
        $this->assertSame([1], $program->nganhHoc()->pluck('nganh_hoc.id')->all());
    }

    public function test_system_catalog_is_read_only_and_includes_legacy_status(): void
    {
        $this->api('GET', '/he-du-hoc')->assertUnauthorized();
        $this->api('GET', '/he-du-hoc', [], $this->token('STUDENT'))->assertForbidden();
        foreach (['ADMIN', 'STAFF'] as $role) {
            $token = $this->token($role);
            $response = $this->api('GET', '/he-du-hoc', [], $token)->assertOk()->assertJsonCount(5, 'data.items');
            $this->assertSame(['id', 'ma_he', 'ten_he', 'trang_thai'], array_keys($response->json('data.items.0')));
            foreach (['D4-1', 'D2-1', 'D2-2', 'D2-3'] as $code) {
                $response->assertJsonFragment(['ma_he' => $code, 'trang_thai' => 'HOAT_DONG']);
            }
            $response->assertJsonFragment(['ma_he' => 'D2', 'trang_thai' => 'NGUNG_HOAT_DONG']);
            foreach (['POST', 'PUT', 'DELETE'] as $method) {
                $this->api($method, '/he-du-hoc', [], $token)->assertStatus(405);
            }
        }
        $this->assertDatabaseCount('he_du_hoc', 5);
    }

    public function test_program_search_status_and_existing_filters_combine(): void
    {
        $token = $this->token();
        $program = ChuongTrinhTruong::create($this->programPayload(['ma_chuong_trinh' => 'FIND%_CODE',
            'ten_chuong_trinh' => 'Tên riêng', 'thang_nhap_hoc' => 9, 'trang_thai' => 'CONG_KHAI']));
        $program->nganhHoc()->attach(1);
        ChuongTrinhTruong::create($this->programPayload(['ma_chuong_trinh' => 'FIND_OTHER',
            'ten_chuong_trinh' => 'Tên riêng', 'thang_nhap_hoc' => 6, 'trang_thai' => 'AN']));
        foreach (['FIND', 'Tên riêng', '%_'] as $search) {
            $filters = ['search' => $search, 'trang_thai' => 'CONG_KHAI', 'truong_id' => 1,
                'he_du_hoc_id' => 1, 'nganh_hoc_id' => 1, 'nam_tuyen_sinh' => 2027, 'per_page' => 1];
            $this->api('GET', '/chuong-trinh-truong?'.http_build_query($filters), [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', $program->id);
        }
        foreach (['NHAP', 'CONG_KHAI', 'AN'] as $status) {
            $this->api('GET', '/chuong-trinh-truong?trang_thai='.$status, [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.trang_thai', $status);
        }
        $this->api('GET', '/chuong-trinh-truong?search=missing', [], $token)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->api('GET', '/chuong-trinh-truong?'.http_build_query(['search' => str_repeat('A', 256), 'trang_thai' => 'INVALID']), [], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['search', 'trang_thai']);
    }

    public function test_program_resource_reports_real_application_references(): void
    {
        $token = $this->token();
        $this->api('GET', '/chuong-trinh-truong/1', [], $token)->assertOk()->assertJsonPath('data.co_ho_so', false);
        $this->api('GET', '/chuong-trinh-truong', [], $token)->assertOk()->assertJsonPath('data.items.0.co_ho_so', false);
        $student = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Test']);
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'REFERENCE', 'hoc_sinh_id' => $student->id,
            'chuong_trinh_truong_id' => 1, 'ngay_bat_dau' => '2026-10-05']);
        $this->api('GET', '/chuong-trinh-truong/1', [], $token)->assertOk()->assertJsonPath('data.co_ho_so', true);
        $this->api('GET', '/chuong-trinh-truong', [], $token)->assertOk()->assertJsonPath('data.items.0.co_ho_so', true);
        $this->api('PUT', '/chuong-trinh-truong/1', ['ten_chuong_trinh' => 'Đã cập nhật'], $token)
            ->assertOk()->assertJsonPath('data.co_ho_so', true);
    }

    public function test_hidden_school_blocks_new_programs_but_preserves_existing_programs(): void
    {
        $token = $this->token();
        foreach (['NHAP', 'CONG_KHAI'] as $index => $status) {
            Truong::findOrFail(1)->update(['trang_thai' => $status]);
            $this->api('POST', '/chuong-trinh-truong', $this->programPayload([
                'ma_chuong_trinh' => 'ALLOWED'.$index, 'nam_tuyen_sinh' => 2028 + $index,
                'thang_nhap_hoc' => [3, 9][$index],
            ]), $token)->assertCreated()->assertJsonPath('data.co_ho_so', false);
        }
        Truong::findOrFail(1)->update(['trang_thai' => 'AN']);
        $this->api('POST', '/chuong-trinh-truong', $this->programPayload([
            'ma_chuong_trinh' => 'BLOCKED', 'thang_nhap_hoc' => 10,
        ]), $token)->assertUnprocessable()->assertJsonValidationErrors('truong_id');
        $this->api('GET', '/chuong-trinh-truong/1', [], $token)->assertOk();
        $this->api('PUT', '/chuong-trinh-truong/1', ['thong_tin_hoc_bong' => 'Giữ chương trình cũ'], $token)
            ->assertOk()->assertJsonPath('data.thong_tin_hoc_bong', 'Giữ chương trình cũ')->assertJsonPath('data.ten_chuong_trinh', 'Đại học 2027');
        $this->assertDatabaseCount('chuong_trinh_truong', 3);
        $this->assertDatabaseMissing('chuong_trinh_truong', ['ma_chuong_trinh' => 'BLOCKED']);
    }

    public function test_labels_are_generated_without_client_input_and_follow_intake_changes(): void
    {
        $token = $this->token();
        Truong::findOrFail(1)->update(['ma_truong' => 'YONSEI', 'ten_truong' => 'Đại học Yonsei']);
        $input = ['truong_id' => 1, 'he_du_hoc_id' => 1, 'nam_tuyen_sinh' => 2028, 'thang_nhap_hoc' => 3];
        $created = $this->api('POST', '/chuong-trinh-truong', $input, $token)->assertCreated()
            ->assertJsonPath('data.ma_chuong_trinh', 'YONSEI_D22_2028_03')
            ->assertJsonPath('data.ten_chuong_trinh', 'Đại học Yonsei - D2-2 - Kỳ tháng 03/2028')
            ->assertJsonPath('data.da_xac_minh_day_du', false)
            ->assertJsonPath('data.nguon_du_lieu', null)->assertJsonPath('data.ngay_xac_minh', null)
            ->assertJsonPath('data.nam_tot_nghiep_tu', null)->assertJsonPath('data.nam_tot_nghiep_den', null);
        $id = $created->json('data.id');
        $this->api('POST', '/chuong-trinh-truong', $input, $token)->assertUnprocessable()->assertJsonValidationErrors('truong_id');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['he_du_hoc_id' => 3, 'nam_tuyen_sinh' => 2029, 'thang_nhap_hoc' => 9], $token)
            ->assertOk()->assertJsonPath('data.ma_chuong_trinh', 'YONSEI_D21_2029_09')
            ->assertJsonPath('data.ten_chuong_trinh', 'Đại học Yonsei - D2-1 - Kỳ tháng 09/2029');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['ma_chuong_trinh' => 'MANUAL', 'ten_chuong_trinh' => 'Manual'], $token)
            ->assertOk()->assertJsonPath('data.ma_chuong_trinh', 'YONSEI_D21_2029_09');
        $this->api('POST', '/chuong-trinh-truong', array_replace($input, ['thang_nhap_hoc' => 9,
            'ma_chuong_trinh' => 'MANUAL', 'ten_chuong_trinh' => 'Manual']), $token)
            ->assertCreated()->assertJsonPath('data.ma_chuong_trinh', 'YONSEI_D22_2028_09');
    }

    public function test_generated_labels_fit_limits_and_avoid_legacy_code_collisions(): void
    {
        $token = $this->token();
        ChuongTrinhTruong::findOrFail(1)->update(['ma_chuong_trinh' => 'T1_D22_2028_03']);
        $this->api('POST', '/chuong-trinh-truong', ['truong_id' => 1, 'he_du_hoc_id' => 1,
            'nam_tuyen_sinh' => 2028, 'thang_nhap_hoc' => 3], $token)->assertCreated()->assertJsonPath('data.ma_chuong_trinh', 'T1_D22_2028_03_2');
        Truong::findOrFail(1)->update(['ma_truong' => str_repeat('Đ', 30), 'ten_truong' => str_repeat('Trường ', 36)]);
        $response = $this->api('POST', '/chuong-trinh-truong', ['truong_id' => 1, 'he_du_hoc_id' => 1,
            'nam_tuyen_sinh' => 2028, 'thang_nhap_hoc' => 9], $token)->assertCreated();
        $this->assertLessThanOrEqual(50, strlen($response->json('data.ma_chuong_trinh')));
        $this->assertMatchesRegularExpression('/^[A-Z0-9_]+_2028_09$/', $response->json('data.ma_chuong_trinh'));
        $this->assertLessThanOrEqual(255, mb_strlen($response->json('data.ten_chuong_trinh')));
        $this->assertStringEndsWith('Kỳ tháng 09/2028', $response->json('data.ten_chuong_trinh'));
    }

    public function test_partial_edit_preserves_hidden_legacy_fields_and_requires_explicit_reverification(): void
    {
        $token = $this->token();
        ChuongTrinhTruong::findOrFail(1)->update(['nam_tot_nghiep_tu' => 2020, 'nam_tot_nghiep_den' => 2026,
            'da_xac_minh_day_du' => true, 'can_danh_gia_thu_cong' => false,
            'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-10-05']);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thong_tin_hoc_bong' => 'Học bổng mới'], $token)
            ->assertOk()->assertJsonPath('data.ma_chuong_trinh', 'CT1')->assertJsonPath('data.ten_chuong_trinh', 'Đại học 2027')
            ->assertJsonPath('data.nam_tot_nghiep_tu', 2020)->assertJsonPath('data.nam_tot_nghiep_den', 2026)
            ->assertJsonPath('data.da_xac_minh_day_du', true)->assertJsonPath('data.can_danh_gia_thu_cong', false)
            ->assertJsonPath('data.nguon_du_lieu', 'https://example.edu/admission')->assertJsonPath('data.ngay_xac_minh', '2026-10-05');
        $this->assertDatabaseHas('chuong_trinh_truong', ['id' => 1, 'da_xac_minh_day_du' => true,
            'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-10-05']);
        $this->api('PUT', '/chuong-trinh-truong/1', ['topik_toi_thieu' => 0, 'da_xac_minh_day_du' => true], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('da_xac_minh_day_du');
        $this->api('PUT', '/chuong-trinh-truong/1', ['topik_toi_thieu' => 0,
            'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-10-05'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('da_xac_minh_day_du');
        $this->assertDatabaseHas('chuong_trinh_truong', ['id' => 1, 'topik_toi_thieu' => null, 'da_xac_minh_day_du' => true]);
        $this->api('PUT', '/chuong-trinh-truong/1', ['topik_toi_thieu' => 0, 'da_xac_minh_day_du' => true,
            'nguon_du_lieu' => 'https://example.edu/admission', 'ngay_xac_minh' => '2026-10-05'], $token)
            ->assertOk()->assertJsonPath('data.da_xac_minh_day_du', true);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_nhap_hoc' => 9, 'da_xac_minh_day_du' => false], $token)
            ->assertOk()->assertJsonPath('data.da_xac_minh_day_du', false)->assertJsonPath('data.ma_chuong_trinh', 'T1_D22_2027_09')
            ->assertJsonPath('data.nam_tot_nghiep_tu', 2020)->assertJsonPath('data.nam_tot_nghiep_den', 2026)
            ->assertJsonPath('data.nguon_du_lieu', 'https://example.edu/admission')->assertJsonPath('data.ngay_xac_minh', '2026-10-05');
        $this->api('PUT', '/chuong-trinh-truong/1', ['trang_thai' => 'CONG_KHAI'], $token)
            ->assertOk()->assertJsonPath('data.da_xac_minh_day_du', false)
            ->assertJsonPath('data.nguon_du_lieu', 'https://example.edu/admission')->assertJsonPath('data.ngay_xac_minh', '2026-10-05');
    }

    public function test_other_conditions_enable_manual_review_without_a_form_checkbox(): void
    {
        $token = $this->token();
        $this->api('POST', '/chuong-trinh-truong', ['truong_id' => 1, 'he_du_hoc_id' => 1,
            'nam_tuyen_sinh' => 2028, 'thang_nhap_hoc' => 3, 'dieu_kien_khac' => 'Phỏng vấn'], $token)
            ->assertCreated()->assertJsonPath('data.can_danh_gia_thu_cong', true)->assertJsonPath('data.da_xac_minh_day_du', false);
        ChuongTrinhTruong::findOrFail(1)->update(['can_danh_gia_thu_cong' => false]);
        $this->api('PUT', '/chuong-trinh-truong/1', ['dieu_kien_khac' => 'Phỏng vấn'], $token)
            ->assertOk()->assertJsonPath('data.can_danh_gia_thu_cong', true);
        $this->api('PUT', '/chuong-trinh-truong/1', ['can_danh_gia_thu_cong' => false], $token)
            ->assertOk()->assertJsonPath('data.can_danh_gia_thu_cong', true);
        $this->api('PUT', '/chuong-trinh-truong/1', ['dieu_kien_khac' => null], $token)
            ->assertOk()->assertJsonPath('data.can_danh_gia_thu_cong', true);
    }

    public function test_intake_month_rules_are_enforced_for_each_system_on_create(): void
    {
        $token = $this->token();
        foreach (['D4-1' => [[3, 6, 9, 12], [1]], 'D2-1' => [[3, 9], [6, 12]],
            'D2-2' => [[3, 9], [6, 12]], 'D2-3' => [[3, 9], [6, 12]]] as $code => [$allowed, $rejected]) {
            $systemId = DB::table('he_du_hoc')->where('ma_he', $code)->value('id');
            foreach ($allowed as $month) {
                $this->api('POST', '/chuong-trinh-truong', ['truong_id' => 1, 'he_du_hoc_id' => $systemId,
                    'nam_tuyen_sinh' => 2035, 'thang_nhap_hoc' => $month], $token)
                    ->assertCreated()->assertJsonPath('data.thang_nhap_hoc', $month)->assertJsonPath('data.he_du_hoc.ma_he', $code);
            }
            foreach ($rejected as $month) {
                $response = $this->api('POST', '/chuong-trinh-truong', ['truong_id' => 1, 'he_du_hoc_id' => $systemId,
                    'nam_tuyen_sinh' => 2035, 'thang_nhap_hoc' => $month], $token)
                    ->assertUnprocessable()->assertJsonValidationErrors('thang_nhap_hoc');
                $this->assertSame('Hệ '.$code.' chỉ tuyển sinh vào tháng '.implode(' hoặc tháng ', $allowed).'.', $response->json('errors.thang_nhap_hoc.0'));
                $this->assertDatabaseMissing('chuong_trinh_truong', ['he_du_hoc_id' => $systemId, 'nam_tuyen_sinh' => 2035, 'thang_nhap_hoc' => $month]);
            }
        }
    }

    public function test_partial_update_checks_new_system_against_preserved_month_and_vice_versa(): void
    {
        $token = $this->token();
        $created = $this->api('POST', '/chuong-trinh-truong', ['truong_id' => 1, 'he_du_hoc_id' => 2,
            'nam_tuyen_sinh' => 2036, 'thang_nhap_hoc' => 12], $token)->assertCreated();
        $id = $created->json('data.id');
        $before = ChuongTrinhTruong::findOrFail($id)->getAttributes();
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['he_du_hoc_id' => 1], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thang_nhap_hoc');
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['thang_nhap_hoc' => 5], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thang_nhap_hoc');
        $this->assertSame($before, ChuongTrinhTruong::findOrFail($id)->getAttributes());
        $this->api('PUT', '/chuong-trinh-truong/'.$id, ['he_du_hoc_id' => 4, 'thang_nhap_hoc' => 9], $token)
            ->assertOk()->assertJsonPath('data.he_du_hoc.ma_he', 'D2-3')->assertJsonPath('data.thang_nhap_hoc', 9);
    }

    public function test_legacy_month_is_preserved_until_system_or_month_changes_and_used_program_stays_locked(): void
    {
        $token = $this->token();
        // Simulate data that predates the month rules, without using the create API.
        ChuongTrinhTruong::findOrFail(1)->update(['thang_nhap_hoc' => 8]);
        $this->api('GET', '/chuong-trinh-truong/1', [], $token)->assertOk()->assertJsonPath('data.thang_nhap_hoc', 8);
        $this->api('PUT', '/chuong-trinh-truong/1', ['he_du_hoc_id' => 1, 'thang_nhap_hoc' => 8,
            'thong_tin_hoc_bong' => 'Cập nhật thông tin khác'], $token)
            ->assertOk()->assertJsonPath('data.thang_nhap_hoc', 8)->assertJsonPath('data.ma_chuong_trinh', 'CT1');
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_nhap_hoc' => 12], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thang_nhap_hoc');
        $this->api('PUT', '/chuong-trinh-truong/1', ['he_du_hoc_id' => 4], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thang_nhap_hoc');
        DB::table('chuong_trinh_truong')->where('id', 1)->update(['he_du_hoc_id' => 5]);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thong_tin_hoc_bong' => 'Giữ hệ legacy'], $token)
            ->assertOk()->assertJsonPath('data.he_du_hoc.ma_he', 'D2')->assertJsonPath('data.thang_nhap_hoc', 8);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_nhap_hoc' => 3], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('thang_nhap_hoc');
        $this->api('PUT', '/chuong-trinh-truong/1', ['he_du_hoc_id' => 1, 'thang_nhap_hoc' => 9], $token)->assertOk();
        $student = $this->account('STUDENT')->hocSinh()->create(['ho_ten' => 'Test']);
        DB::table('ho_so_du_hoc')->insert(['ma_ho_so' => 'MONTH_LOCK', 'hoc_sinh_id' => $student->id,
            'chuong_trinh_truong_id' => 1, 'ngay_bat_dau' => '2026-10-05']);
        $this->api('PUT', '/chuong-trinh-truong/1', ['thang_nhap_hoc' => 3], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('truong_id');
        $this->assertDatabaseHas('chuong_trinh_truong', ['id' => 1, 'he_du_hoc_id' => 1, 'thang_nhap_hoc' => 9]);
    }
}
