<?php

namespace Tests\Feature;

use App\Models\Banner;
use App\Models\NguoiDung;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class BannerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_09_18_000001_create_nguoi_dung_table.php'))->up();
        TruongSqliteSchema::createCheckedTable('banner', '2026_09_18_000020_create_banner_table.php');
        (require database_path('migrations/2026_10_04_000001_make_banner_tieu_de_nullable.php'))->up();
        Storage::fake('public');
    }

    private function token(string $role = 'ADMIN'): string
    {
        $user = new NguoiDung;
        $user->forceFill(['email' => $role.'@banner.test', 'password' => 'BannerTest@123',
            'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return app('tymon.jwt')->fromUser($user);
    }

    private function image(): UploadedFile
    {
        // A real PNG fixture, requiring no GD extension and no production file writes.
        return UploadedFile::fake()->createWithContent('banner.png', base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=',
        ));
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api'.$path, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['tieu_de' => 'Hành trình cùng HP', 'hinh_anh' => $this->image(),
            'vi_tri' => 'TRANG_CHU', 'thu_tu' => 3, 'trang_thai' => 'HIEN'], $overrides);
    }

    private function banner(array $overrides = []): Banner
    {
        return Banner::create(array_replace(['tieu_de' => 'Banner', 'hinh_anh' => 'banners/example.png',
            'vi_tri' => 'TRANG_CHU', 'thu_tu' => 0, 'trang_thai' => 'HIEN'], $overrides));
    }

    public static function deniedRoles(): array
    {
        return ['guest' => [null, 401], 'staff' => ['STAFF', 403], 'student' => ['STUDENT', 403]];
    }

    #[DataProvider('deniedRoles')]
    public function test_only_admin_can_access_all_management_endpoints(?string $role, int $status): void
    {
        $token = $role ? $this->token($role) : null;
        foreach ([['GET', '/banner'], ['POST', '/banner'], ['GET', '/banner/1'], ['PUT', '/banner/1']] as [$method, $path]) {
            $this->api($method, $path, [], $token)->assertStatus($status);
        }
        $this->assertDatabaseCount('banner', 0);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function test_admin_uploads_lists_reads_and_changes_visibility(): void
    {
        $token = $this->token();
        $response = $this->api('POST', '/banner', $this->payload(['lien_ket' => 'https://example.test/']), $token)
            ->assertCreated()->assertJsonPath('data.vi_tri', 'TRANG_CHU')->assertJsonPath('data.thu_tu', 3);
        $id = $response->json('data.id');
        $this->assertDatabaseHas('banner', ['id' => $id, 'tieu_de' => 'Hành trình cùng HP']);
        $path = $response->json('data.hinh_anh');
        $this->assertStringStartsWith('banners/', $path);
        $this->assertSame($path, Banner::findOrFail($id)->hinh_anh);
        Storage::disk('public')->assertExists($path);
        $response->assertJsonPath('data.hinh_anh_url', Storage::disk('public')->url($path));
        $this->api('GET', '/banner?per_page=1', [], $token)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->api('GET', '/banner/'.$id, [], $token)->assertOk()->assertJsonPath('data.tieu_de', 'Hành trình cùng HP');
        $this->api('GET', '/public/banner')->assertOk()->assertJsonPath('data.items.0.id', $id);
        $this->api('PUT', '/banner/'.$id, ['trang_thai' => 'AN'], $token)->assertOk()->assertJsonPath('data.trang_thai', 'AN');
        $this->api('GET', '/public/banner')->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('PUT', '/banner/'.$id, ['trang_thai' => 'HIEN'], $token)->assertOk();
        $this->api('GET', '/public/banner')->assertJsonPath('data.items.0.id', $id);
        $this->api('GET', '/banner/999', [], $token)->assertNotFound();
    }

    public static function optionalTitles(): array
    {
        return ['omitted' => [[]], 'null' => [['tieu_de' => null]],
            'empty' => [['tieu_de' => '']], 'whitespace' => [['tieu_de' => '   ']]];
    }

    #[DataProvider('optionalTitles')]
    public function test_banner_without_title_is_saved_as_null_and_available_publicly(array $title): void
    {
        $token = $this->token();
        $payload = $this->payload();
        unset($payload['tieu_de']);
        $created = $this->api('POST', '/banner', array_replace($payload, $title), $token)
            ->assertCreated()->assertJsonPath('data.tieu_de', null);
        $id = $created->json('data.id');
        $this->assertDatabaseHas('banner', ['id' => $id, 'tieu_de' => null]);
        $this->api('GET', '/public/banner')->assertOk()
            ->assertJsonPath('data.items.0.id', $id)
            ->assertJsonPath('data.items.0.tieu_de', null)
            ->assertJsonPath('data.items.0.hinh_anh_url', $created->json('data.hinh_anh_url'));
    }

    public function test_update_can_omit_or_clear_title_without_replacing_image(): void
    {
        $token = $this->token();
        $banner = $this->banner();
        $this->api('PUT', '/banner/'.$banner->id, ['thu_tu' => 7], $token)
            ->assertOk()->assertJsonPath('data.tieu_de', 'Banner');
        foreach (['', null] as $title) {
            $this->api('PUT', '/banner/'.$banner->id, ['tieu_de' => 'Tiêu đề thật'], $token)->assertOk();
            $this->api('PUT', '/banner/'.$banner->id, ['tieu_de' => $title], $token)
                ->assertOk()->assertJsonPath('data.tieu_de', null)
                ->assertJsonPath('data.hinh_anh', $banner->hinh_anh);
            $this->assertDatabaseHas('banner', ['id' => $banner->id, 'tieu_de' => null]);
        }
    }

    public function test_title_migration_refuses_rollback_with_null_titles_without_changing_data(): void
    {
        $banner = $this->banner(['tieu_de' => null]);
        $before = $banner->fresh()->getAttributes();
        $migration = require database_path('migrations/2026_10_04_000001_make_banner_tieu_de_nullable.php');
        try {
            $migration->down();
            $this->fail('Rollback must refuse NULL titles.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('banner.tieu_de còn giá trị NULL', $exception->getMessage());
        }
        $this->assertSame($before, $banner->fresh()->getAttributes());
        $this->assertTrue(collect(Schema::getColumns('banner'))->firstWhere('name', 'tieu_de')['nullable']);
    }

    public function test_title_migration_can_roll_back_and_reapply_without_losing_rows(): void
    {
        $banner = $this->banner();
        $before = $banner->fresh()->getAttributes();
        $migration = require database_path('migrations/2026_10_04_000001_make_banner_tieu_de_nullable.php');
        $migration->down();
        $this->assertFalse(collect(Schema::getColumns('banner'))->firstWhere('name', 'tieu_de')['nullable']);
        $this->assertSame($before, $banner->fresh()->getAttributes());
        $migration->up();
        $this->assertTrue(collect(Schema::getColumns('banner'))->firstWhere('name', 'tieu_de')['nullable']);
        $this->assertSame($before, $banner->fresh()->getAttributes());
        $this->assertDatabaseCount('banner', 1);
    }

    public function test_update_keeps_image_without_upload_and_replaces_it_using_multipart_method_override(): void
    {
        $token = $this->token();
        $created = $this->api('POST', '/banner', $this->payload(), $token)->assertCreated();
        $id = $created->json('data.id');
        $oldPath = $created->json('data.hinh_anh');
        Storage::disk('public')->put('banners/unrelated.png', 'keep');
        $this->api('PUT', '/banner/'.$id, ['tieu_de' => 'Đã sửa', 'lien_ket' => null], $token)
            ->assertOk()->assertJsonPath('data.hinh_anh', $oldPath)->assertJsonPath('data.tieu_de', 'Đã sửa');

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $response = $this->withToken($token)->withHeader('Accept', 'application/json')
            ->post('/api/banner/'.$id, ['_method' => 'PUT', 'hinh_anh' => $this->image()])->assertOk();
        $this->assertNotSame($oldPath, $response->json('data.hinh_anh'));
        Storage::disk('public')->assertExists([$oldPath, 'banners/unrelated.png', $response->json('data.hinh_anh')]);
    }

    public function test_public_filters_status_position_and_schedule_and_sorts_deterministically(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 3)->setTime(12, 0));
        $later = $this->banner(['thu_tu' => 8]);
        $first = $this->banner(['thu_tu' => 1, 'hien_thi_tu' => now(), 'hien_thi_den' => now()]);
        $second = $this->banner(['thu_tu' => 1, 'hien_thi_den' => now()->addHour()]);
        $this->banner(['trang_thai' => 'AN']);
        $this->banner(['vi_tri' => 'VI_TRI_KHAC']);
        $this->banner(['hien_thi_tu' => now()->addSecond()]);
        $this->banner(['hien_thi_den' => now()->subSecond()]);

        $response = $this->api('GET', '/public/banner?vi_tri=VI_TRI_KHAC&trang_thai=AN', [], 'invalid-token')->assertOk();
        $this->assertSame([$first->id, $second->id, $later->id], array_column($response->json('data.items'), 'id'));
        $this->travel(2)->seconds();
        $this->api('GET', '/public/banner')->assertOk()->assertJsonMissing(['id' => $first->id]);
    }

    public function test_public_empty_database_returns_an_empty_list(): void
    {
        $this->api('GET', '/public/banner')->assertOk()->assertJsonPath('success', true)->assertJsonPath('data.items', []);
    }

    public function test_validation_rejects_missing_fields_bad_links_uploads_and_schema_limits(): void
    {
        $token = $this->token();
        $this->api('POST', '/banner', [], $token)->assertUnprocessable()->assertJsonValidationErrors(['vi_tri', 'hinh_anh']);
        $cases = [
            ['tieu_de', str_repeat('a', 256)], ['tieu_de', ['invalid']], ['vi_tri', 'KHAC'], ['thu_tu', -1], ['thu_tu', 65536],
            ['thu_tu', 1.5], ['trang_thai', 'CONG_KHAI'], ['lien_ket', 'javascript:alert(1)'],
            ['hien_thi_tu', 'not-a-date'], ['hinh_anh', 'banners/arbitrary.png'],
            ['hinh_anh', UploadedFile::fake()->createWithContent('fake.png', '<?php echo 1;')],
            ['hinh_anh', UploadedFile::fake()->createWithContent('image.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>')],
            ['hinh_anh', $this->image()->size(4097)],
        ];
        foreach ($cases as [$field, $value]) {
            $this->api('POST', '/banner', $this->payload([$field => $value]), $token)
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->assertDatabaseCount('banner', 0);
        $this->assertCount(0, Storage::disk('public')->allFiles());
    }

    public function test_schedule_validation_checks_the_result_of_partial_updates_and_can_clear_limits(): void
    {
        $token = $this->token();
        $this->api('POST', '/banner', $this->payload(['hien_thi_tu' => '2026-10-04 00:00:00', 'hien_thi_den' => '2026-10-03 00:00:00']), $token)
            ->assertUnprocessable()->assertJsonValidationErrors('hien_thi_den');
        $banner = $this->banner(['hien_thi_tu' => '2026-10-03 00:00:00', 'hien_thi_den' => '2026-10-04 00:00:00']);
        $this->api('PUT', '/banner/'.$banner->id, ['hien_thi_tu' => '2026-10-05 00:00:00'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('hien_thi_den');
        $this->api('PUT', '/banner/'.$banner->id, ['hien_thi_tu' => null, 'hien_thi_den' => null], $token)
            ->assertOk()->assertJsonPath('data.hien_thi_tu', null)->assertJsonPath('data.hien_thi_den', null);
        $created = $this->api('POST', '/banner', ['tieu_de' => 'Mặc định', 'vi_tri' => 'TRANG_CHU', 'hinh_anh' => $this->image()], $token);
        $created->assertCreated()->assertJsonPath('data.trang_thai', 'AN')->assertJsonPath('data.thu_tu', 0);
    }

    public function test_database_failure_only_removes_the_new_upload_and_preserves_existing_files(): void
    {
        $token = $this->token();
        $banner = $this->banner();
        Storage::disk('public')->put($banner->hinh_anh, 'original');
        Banner::updating(function () {
            throw new RuntimeException('Simulated failure');
        });
        $this->withoutExceptionHandling();
        try {
            $this->api('PUT', '/banner/'.$banner->id, ['hinh_anh' => $this->image()], $token);
            $this->fail('Expected database failure.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Simulated failure', $exception->getMessage());
        } finally {
            Banner::flushEventListeners();
        }
        $this->assertSame([$banner->hinh_anh], Storage::disk('public')->allFiles());
        $this->assertSame($banner->hinh_anh, $banner->fresh()->hinh_anh);
    }
}
