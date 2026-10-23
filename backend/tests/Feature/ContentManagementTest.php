<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class ContentManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000017_create_danh_muc_tin_table.php',
            '2026_09_18_000019_create_dich_vu_table.php', '2026_10_15_000002_create_noi_dung_trang_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        TruongSqliteSchema::createCheckedTable('tin_tuc', '2026_09_18_000018_create_tin_tuc_table.php');
    }

    private function token(string $role = 'ADMIN'): string
    {
        $account = new NguoiDung;
        $account->forceFill(['email' => strtolower($role).'@content.test', 'password' => 'ContentTest@123', 'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();
        return app('tymon.jwt')->fromUser($account);
    }

    private function api(string $method, string $path, array $data = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $headers = $token ? ['Authorization' => 'Bearer '.$token] : [];
        return $this->json($method, '/api'.$path, $data, $headers);
    }

    public function test_lookup_by_code_reads_hidden_pages_and_distinguishes_missing_records_from_bad_routes(): void
    {
        $admin = $this->token();
        foreach (['GIOI_THIEU', 'LIEN_HE'] as $code) {
            $path = '/noi-dung/trang/theo-ma/'.$code;
            $this->api('GET', $path, [], $admin)->assertOk()->assertJsonPath('success', true)->assertJsonPath('data', null);
            $payload = ['ma_trang' => $code, 'tieu_de' => $code, 'tom_tat' => null, 'noi_dung' => 'Nội dung ban đầu', 'trang_thai' => 'AN'];
            $created = $this->api('POST', '/noi-dung/trang', $payload, $admin)->assertCreated();
            $id = $created->json('data.id');
            $this->api('GET', $path, [], $admin)->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('data.tom_tat', null);
            $this->api('GET', '/noi-dung/trang/'.$id, [], $admin)->assertOk()->assertJsonPath('data.ma_trang', $code);
            $this->api('GET', '/public/noi-dung/'.$code)->assertNotFound();
            $this->api('PUT', '/noi-dung/trang/'.$id, [...$payload, 'noi_dung' => 'Nội dung đã sửa', 'trang_thai' => 'CONG_KHAI'], $admin)
                ->assertOk()->assertJsonPath('data.tom_tat', null);
            $this->api('GET', $path, [], $admin)->assertOk()->assertJsonPath('data.noi_dung', 'Nội dung đã sửa');
            $this->api('GET', '/public/noi-dung/'.$code)->assertOk()->assertJsonPath('data.noi_dung', 'Nội dung đã sửa');
            $this->api('POST', '/noi-dung/trang', $payload, $admin)->assertUnprocessable()->assertJsonValidationErrors('ma_trang');
            $this->assertSame(1, DB::table('noi_dung_trang')->where('ma_trang', $code)->count());
        }
        $this->api('GET', '/noi-dung/trang/theo-ma/INVALID', [], $admin)->assertNotFound();
        $this->api('GET', '/noi-dung/trang/9999', [], $admin)->assertNotFound();
        $this->assertDatabaseCount('noi_dung_trang', 2);
    }

    public function test_category_name_is_unique_on_create_and_update_but_allows_its_own_name(): void
    {
        $admin = $this->token();
        $first = $this->api('POST', '/noi-dung/danh-muc-tin', ['ten_danh_muc' => 'Danh mục A', 'duong_dan' => 'danh-muc-a', 'mo_ta' => null], $admin)->assertCreated()->json('data.id');
        $second = $this->api('POST', '/noi-dung/danh-muc-tin', ['ten_danh_muc' => 'Danh mục B', 'duong_dan' => 'danh-muc-b', 'mo_ta' => null], $admin)->assertCreated()->json('data.id');
        $this->api('POST', '/noi-dung/danh-muc-tin', ['ten_danh_muc' => 'Danh mục A', 'duong_dan' => 'duong-dan-khac'], $admin)
            ->assertUnprocessable()->assertJsonValidationErrors('ten_danh_muc');
        $this->api('PUT', '/noi-dung/danh-muc-tin/'.$second, ['ten_danh_muc' => 'Danh mục A'], $admin)
            ->assertUnprocessable()->assertJsonValidationErrors('ten_danh_muc');
        $this->api('PUT', '/noi-dung/danh-muc-tin/'.$first, ['ten_danh_muc' => 'Danh mục A', 'mo_ta' => null], $admin)
            ->assertOk()->assertJsonPath('data.mo_ta', null);
        $this->api('PUT', '/noi-dung/danh-muc-tin/'.$second, ['ten_danh_muc' => 'Danh mục B đã sửa', 'mo_ta' => null], $admin)->assertOk();
        $this->assertDatabaseHas('danh_muc_tin', ['id' => $first, 'ten_danh_muc' => 'Danh mục A', 'mo_ta' => null]);
        $this->assertDatabaseHas('danh_muc_tin', ['id' => $second, 'ten_danh_muc' => 'Danh mục B đã sửa', 'mo_ta' => null]);
        $this->assertDatabaseCount('danh_muc_tin', 2);
    }

    public function test_service_and_news_pagination_nullable_edits_and_empty_last_page(): void
    {
        $admin = $this->token();
        $category = $this->api('POST', '/noi-dung/danh-muc-tin', ['ten_danh_muc' => 'Tin du học', 'duong_dan' => 'tin-du-hoc'], $admin)->assertCreated()->json('data.id');
        foreach (['dich-vu', 'tin-tuc'] as $module) {
            $path = '/noi-dung/'.$module;
            $this->api('GET', $path, [], $admin)->assertOk()->assertJsonCount(0, 'data.items')->assertJsonPath('data.pagination.total', 0);
            $ids = [];
            for ($i = 1; $i <= 16; $i++) {
                $payload = ['duong_dan' => 'bai-'.$i, 'tom_tat' => null, 'noi_dung' => 'Nội dung '.$i];
                $payload += $module === 'dich-vu' ? ['ten_dich_vu' => 'Dịch vụ '.$i] : ['tieu_de' => 'Bài '.$i, 'danh_muc_tin_id' => $category];
                $ids[] = $this->api('POST', $path, $payload, $admin)->assertCreated()->json('data.id');
            }
            $firstPage = $this->api('GET', $path.'?page=1', [], $admin)->assertOk()->assertJsonCount(15, 'data.items')->assertJsonPath('data.pagination.last_page', 2);
            $secondPage = $this->api('GET', $path.'?page=2', [], $admin)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.pagination.total', 16);
            $this->assertEmpty(array_intersect(array_column($firstPage->json('data.items'), 'id'), array_column($secondPage->json('data.items'), 'id')));
            $this->api('PUT', $path.'/'.$ids[1], ['noi_dung' => 'Sửa bản ghi B', 'tom_tat' => null], $admin)->assertOk()->assertJsonPath('data.tom_tat', null);
            $this->api('GET', $path.'/'.$ids[0], [], $admin)->assertOk()->assertJsonPath('data.noi_dung', 'Nội dung 1');
            $this->api('GET', $path.'/'.$ids[1], [], $admin)->assertOk()->assertJsonPath('data.noi_dung', 'Sửa bản ghi B');
            $this->api('DELETE', $path.'/'.$secondPage->json('data.items.0.id'), [], $admin)->assertOk();
            $this->api('GET', $path.'?page=2', [], $admin)->assertOk()->assertJsonCount(0, 'data.items')->assertJsonPath('data.pagination.last_page', 1);
            $this->api('GET', $path.'?page=1', [], $admin)->assertOk()->assertJsonCount(15, 'data.items');
            $this->api('GET', $path.'?page=0', [], $admin)->assertUnprocessable();
        }
    }

    public function test_utc_publish_time_is_preserved_on_edit_and_controls_public_visibility(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-16 09:59:00', 'UTC'));
        $admin = $this->token();
        $category = $this->api('POST', '/noi-dung/danh-muc-tin', ['ten_danh_muc' => 'Lịch xuất bản', 'duong_dan' => 'lich-xuat-ban'], $admin)->assertCreated()->json('data.id');
        $post = $this->api('POST', '/noi-dung/tin-tuc', ['danh_muc_tin_id' => $category, 'tieu_de' => 'Bài hẹn giờ', 'duong_dan' => 'bai-hen-gio', 'noi_dung' => 'Nội dung', 'tom_tat' => null,
            'trang_thai' => 'CONG_KHAI', 'xuat_ban_luc' => '2026-10-16 10:00:37'], $admin)->assertCreated();
        $id = $post->json('data.id');
        $this->assertSame('2026-10-16T10:00:37.000000Z', $post->json('data.xuat_ban_luc'));
        $this->api('PUT', '/noi-dung/tin-tuc/'.$id, ['tieu_de' => 'Đã sửa', 'tom_tat' => null, 'xuat_ban_luc' => '2026-10-16 10:00:37'], $admin)->assertOk();
        $this->assertDatabaseHas('tin_tuc', ['id' => $id, 'xuat_ban_luc' => '2026-10-16 10:00:37', 'tom_tat' => null]);
        $this->api('GET', '/public/tin-tuc')->assertOk()->assertJsonCount(0, 'data.items');
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-10-16 10:00:37', 'UTC'));
        $this->api('GET', '/public/tin-tuc')->assertOk()->assertJsonPath('data.items.0.tieu_de', 'Đã sửa');
    }

    public function test_content_endpoints_reject_guests_staff_and_students_for_reads_and_writes(): void
    {
        foreach ([null, 'STAFF', 'STUDENT'] as $role) {
            $token = $role ? $this->token($role) : null;
            $status = $role ? 403 : 401;
            foreach (['trang', 'dich-vu', 'danh-muc-tin', 'tin-tuc'] as $module) {
                $path = '/noi-dung/'.$module;
                foreach ([['GET', $path], ['GET', $path.'/1'], ['POST', $path], ['PUT', $path.'/1']] as [$method, $url]) {
                    $this->api($method, $url, [], $token)->assertStatus($status);
                }
                if ($module !== 'trang') $this->api('DELETE', $path.'/1', [], $token)->assertStatus($status);
            }
            foreach (['GIOI_THIEU', 'LIEN_HE'] as $code) {
                $this->api('GET', '/noi-dung/trang/theo-ma/'.$code, [], $token)->assertStatus($status);
            }
        }
        foreach (['noi_dung_trang', 'dich_vu', 'danh_muc_tin', 'tin_tuc'] as $table) $this->assertDatabaseCount($table, 0);
    }

    public function test_page_content_is_admin_only_and_public_only_reads_published_rows(): void
    {
        $admin = $this->token();
        $this->api('POST', '/noi-dung/trang', ['ma_trang' => 'GIOI_THIEU', 'tieu_de' => 'Về HP', 'noi_dung' => 'Bản nháp', 'trang_thai' => 'AN'], $admin)->assertCreated();
        $this->api('GET', '/public/noi-dung/GIOI_THIEU')->assertNotFound();
        $this->api('PUT', '/noi-dung/trang/1', ['trang_thai' => 'CONG_KHAI'], $admin)->assertOk();
        $this->api('GET', '/public/noi-dung/GIOI_THIEU')->assertOk()->assertJsonPath('data.noi_dung', 'Bản nháp');
        foreach (['STAFF', 'STUDENT'] as $role) {
            $this->api('POST', '/noi-dung/trang', ['ma_trang' => 'LIEN_HE', 'tieu_de' => 'Liên hệ', 'noi_dung' => 'Nội dung'], $this->token($role))->assertForbidden();
        }
        $this->api('POST', '/noi-dung/trang', ['ma_trang' => 'LIEN_HE', 'tieu_de' => 'Liên hệ', 'noi_dung' => 'Nội dung'], null)->assertUnauthorized();
    }

    public function test_service_crud_and_public_filter(): void
    {
        $admin = $this->token();
        $created = $this->api('POST', '/noi-dung/dich-vu', ['ten_dich_vu' => 'Tư vấn hồ sơ', 'duong_dan' => 'tu-van-ho-so', 'noi_dung' => 'Nội dung dịch vụ', 'trang_thai' => 'NHAP'], $admin)->assertCreated();
        $id = $created->json('data.id');
        $this->api('GET', '/public/dich-vu')->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('PUT', '/noi-dung/dich-vu/'.$id, ['trang_thai' => 'CONG_KHAI'], $admin)->assertOk();
        $this->api('GET', '/public/dich-vu')->assertOk()->assertJsonPath('data.items.0.duong_dan', 'tu-van-ho-so');
        $this->api('GET', '/public/dich-vu/tu-van-ho-so')->assertOk()->assertJsonPath('data.ten_dich_vu', 'Tư vấn hồ sơ');
        $this->api('DELETE', '/noi-dung/dich-vu/'.$id, [], $this->token('STAFF'))->assertForbidden();
    }

    public function test_news_requires_active_category_and_publish_time(): void
    {
        $admin = $this->token();
        $category = $this->api('POST', '/noi-dung/danh-muc-tin', ['ten_danh_muc' => 'Du học', 'duong_dan' => 'du-hoc'], $admin)->assertCreated();
        $categoryId = $category->json('data.id');
        $payload = ['danh_muc_tin_id' => $categoryId, 'tieu_de' => 'Thông tin mới', 'duong_dan' => 'thong-tin-moi', 'noi_dung' => 'Nội dung bài'];
        $created = $this->api('POST', '/noi-dung/tin-tuc', $payload, $admin)->assertCreated();
        $id = $created->json('data.id');
        $this->api('GET', '/public/tin-tuc')->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('PUT', '/noi-dung/tin-tuc/'.$id, ['trang_thai' => 'CONG_KHAI'], $admin)->assertUnprocessable()->assertJsonValidationErrors('xuat_ban_luc');
        $this->api('PUT', '/noi-dung/tin-tuc/'.$id, ['trang_thai' => 'CONG_KHAI', 'xuat_ban_luc' => now()->subMinute()->format('Y-m-d H:i:s')], $admin)->assertOk();
        $this->api('GET', '/public/tin-tuc')->assertOk()->assertJsonPath('data.items.0.duong_dan', 'thong-tin-moi')->assertJsonMissingPath('data.items.0.nguoi_tao_id');
        $this->api('GET', '/public/tin-tuc/thong-tin-moi')->assertOk()->assertJsonPath('data.tieu_de', 'Thông tin mới')->assertJsonMissingPath('data.nguoi_tao_id');
        $this->api('PUT', '/noi-dung/danh-muc-tin/'.$categoryId, ['trang_thai' => 'NGUNG_HOAT_DONG'], $admin)->assertOk();
        $this->api('GET', '/public/tin-tuc')->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('DELETE', '/noi-dung/danh-muc-tin/'.$categoryId, [], $admin)->assertConflict();
    }
}
