<?php

namespace Tests\Feature;

use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class NganhHocTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php',
            '2026_09_18_000007_create_truong_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php', true);
        DB::table('nganh_hoc')->insert([
            ['id' => 1, 'ma_nganh' => 'CNTT', 'ten_nganh' => 'Công nghệ thông tin', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 2, 'ma_nganh' => 'OLD', 'ten_nganh' => 'Ngành cũ', 'trang_thai' => 'NGUNG_HOAT_DONG'],
        ]);
    }

    private function token(string $role = 'ADMIN'): string
    {
        $account = new NguoiDung;
        $account->forceFill(['email' => $role.'@duhoc.test', 'password' => 'MatKhau@123',
            'role' => $role, 'trang_thai' => 'HOAT_DONG'])->save();

        return app('tymon.jwt')->fromUser($account);
    }

    private function api(string $method, string $suffix = '', array $data = [], ?string $token = null): TestResponse
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        return $this->json($method, '/api/nganh-hoc'.$suffix, $data, $token ? ['Authorization' => 'Bearer '.$token] : []);
    }

    public function test_permissions_allow_admin_management_and_staff_read_only(): void
    {
        $student = $this->token('STUDENT');
        foreach ([['GET', ''], ['GET', '/1'], ['POST', ''], ['PUT', '/1']] as [$method, $suffix]) {
            $this->api($method, $suffix)->assertUnauthorized();
            $this->api($method, $suffix, [], $student)->assertForbidden();
        }
        foreach (['ADMIN', 'STAFF'] as $role) {
            $token = $this->token($role);
            $this->api('GET', '', [], $token)->assertOk()->assertJsonPath('data.pagination.total', 2);
            $detail = $this->api('GET', '/1', [], $token)->assertOk()->assertJsonPath('data.ma_nganh', 'CNTT');
            $this->assertSame(['id', 'ma_nganh', 'ten_nganh', 'mo_ta', 'trang_thai'], array_keys($detail->json('data')));
            if ($role === 'STAFF') {
                $this->api('POST', '', ['ma_nganh' => 'NEW', 'ten_nganh' => 'New'], $token)->assertForbidden();
                $this->api('PUT', '/1', ['trang_thai' => 'NGUNG_HOAT_DONG'], $token)->assertForbidden();
            }
        }
        $this->assertDatabaseCount('nganh_hoc', 2);
        $this->assertDatabaseHas('nganh_hoc', ['id' => 1, 'trang_thai' => 'HOAT_DONG']);
    }

    public function test_admin_creates_normalized_codes_and_names_need_not_be_unique(): void
    {
        $token = $this->token();
        $created = $this->api('POST', '', ['ma_nganh' => '  new  ', 'ten_nganh' => '  Công nghệ thông tin  ', 'mo_ta' => ''], $token)
            ->assertCreated()->assertJsonPath('data.ma_nganh', 'NEW')->assertJsonPath('data.ten_nganh', 'Công nghệ thông tin')
            ->assertJsonPath('data.mo_ta', null)->assertJsonPath('data.trang_thai', 'HOAT_DONG');
        $id = $created->json('data.id');
        $this->api('PUT', '/'.$id, ['ma_nganh' => ' new ', 'ten_nganh' => 'Ngành cũ', 'mo_ta' => "Dòng 1\nDòng 2"], $token)
            ->assertOk()->assertJsonPath('data.ma_nganh', 'NEW')->assertJsonPath('data.mo_ta', "Dòng 1\nDòng 2");
        $this->api('PUT', '/'.$id, ['mo_ta' => null], $token)->assertOk()->assertJsonPath('data.ma_nganh', 'NEW')->assertJsonPath('data.mo_ta', null);
        $this->assertDatabaseCount('nganh_hoc', 3);
    }

    public function test_validation_enforces_code_uniqueness_schema_limits_and_status(): void
    {
        $token = $this->token();
        $this->api('POST', '', [], $token)->assertUnprocessable()->assertJsonValidationErrors(['ma_nganh', 'ten_nganh']);
        $this->api('POST', '', ['ma_nganh' => ' cntt ', 'ten_nganh' => 'Khác'], $token)
            ->assertUnprocessable()->assertJsonValidationErrors('ma_nganh');
        $this->api('PUT', '/2', ['ma_nganh' => ' cntt '], $token)->assertUnprocessable()->assertJsonValidationErrors('ma_nganh');
        foreach ([['ma_nganh' => str_repeat('A', 31), 'ten_nganh' => str_repeat('B', 151), 'mo_ta' => str_repeat('C', 16001)],
            ['ma_nganh' => '  ', 'ten_nganh' => '  '], ['mo_ta' => ['invalid']], ['trang_thai' => 'INVALID'], ['trang_thai' => null]] as $invalid) {
            $this->api('PUT', '/1', $invalid, $token)->assertUnprocessable()->assertJsonValidationErrors(array_keys($invalid));
        }
        $this->api('PUT', '/1', ['ma_nganh' => str_repeat('A', 30), 'ten_nganh' => str_repeat('B', 150), 'mo_ta' => str_repeat('C', 16000)], $token)->assertOk();
        $this->api('GET', '/999', [], $token)->assertNotFound();
        $this->api('PUT', '/999', ['ten_nganh' => 'Không có'], $token)->assertNotFound();
        $this->api('DELETE', '/1', [], $token)->assertStatus(405);
        $this->assertDatabaseCount('nganh_hoc', 2);
    }

    public function test_search_status_and_pagination_use_filtered_database_results(): void
    {
        $token = $this->token();
        DB::table('nganh_hoc')->insert([
            ['ma_nganh' => 'CNTT_OLD', 'ten_nganh' => 'Công nghệ thông tin', 'trang_thai' => 'NGUNG_HOAT_DONG'],
            ['ma_nganh' => 'LITERAL%_', 'ten_nganh' => 'Tên riêng', 'trang_thai' => 'HOAT_DONG'],
        ]);
        foreach (['CNTT', 'Công nghệ'] as $search) {
            $this->api('GET', '?'.http_build_query(['search' => $search, 'trang_thai' => 'HOAT_DONG']), [], $token)
                ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.id', 1);
        }
        $this->api('GET', '?'.http_build_query(['search' => '%_']), [], $token)
            ->assertOk()->assertJsonPath('data.pagination.total', 1)->assertJsonPath('data.items.0.ma_nganh', 'LITERAL%_');
        $this->api('GET', '?trang_thai=NGUNG_HOAT_DONG&per_page=1&page=2', [], $token)
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', 2)
            ->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.last_page', 2);
        $this->api('GET', '?search=NO_MATCH', [], $token)->assertOk()->assertJsonPath('data.items', [])->assertJsonPath('data.pagination.total', 0);
        $this->api('GET', '?trang_thai=BAD&per_page=101&page=0', [], $token)
            ->assertUnprocessable()->assertJsonValidationErrors(['trang_thai', 'per_page', 'page']);
    }

    public function test_editing_and_retiring_a_used_industry_preserves_existing_program_links(): void
    {
        $token = $this->token();
        DB::table('khu_vuc')->insert(['id' => 1, 'ma_khu_vuc' => 'TEST', 'ten_khu_vuc' => 'Test']);
        DB::table('he_du_hoc')->insert(['id' => 1, 'ma_he' => 'D2-2', 'ten_he' => 'Đại học']);
        DB::table('truong')->insert(['id' => 1, 'ma_truong' => 'TEST', 'ten_truong' => 'Test', 'khu_vuc_id' => 1]);
        DB::table('chuong_trinh_truong')->insert(['id' => 1, 'ma_chuong_trinh' => 'TEST', 'ten_chuong_trinh' => 'Test',
            'truong_id' => 1, 'he_du_hoc_id' => 1, 'nam_tuyen_sinh' => 2027, 'thang_nhap_hoc' => 3]);
        DB::table('chuong_trinh_nganh')->insert(['chuong_trinh_truong_id' => 1, 'nganh_hoc_id' => 1]);
        $program = DB::table('chuong_trinh_truong')->find(1);
        $pivot = DB::table('chuong_trinh_nganh')->get()->toJson();
        $this->api('PUT', '/1', ['ten_nganh' => 'Tên đã sửa', 'mo_ta' => 'Mô tả mới', 'trang_thai' => 'NGUNG_HOAT_DONG', 'chuong_trinh_truong_id' => 999], $token)
            ->assertOk()->assertJsonPath('data.ten_nganh', 'Tên đã sửa')->assertJsonPath('data.ma_nganh', 'CNTT')
            ->assertJsonPath('data.trang_thai', 'NGUNG_HOAT_DONG');
        $this->assertEquals($program, DB::table('chuong_trinh_truong')->find(1));
        $this->assertSame($pivot, DB::table('chuong_trinh_nganh')->get()->toJson());
        $this->assertDatabaseHas('nganh_hoc', ['id' => 1, 'mo_ta' => 'Mô tả mới']);
    }
}
