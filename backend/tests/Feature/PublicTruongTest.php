<?php

namespace Tests\Feature;

use App\Models\ChuongTrinhTruong;
use App\Models\Truong;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class PublicTruongTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000002_create_khu_vuc_table.php', '2026_09_18_000003_create_he_du_hoc_table.php',
            '2026_09_18_000004_create_nganh_hoc_table.php', '2026_09_18_000007_create_truong_table.php',
            '2026_10_04_000002_change_truong_dia_chi_to_text.php',
            '2026_10_15_000001_add_ten_tieng_anh_to_truong_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php', true);
        DB::table('khu_vuc')->insert([
            ['id' => 1, 'ma_khu_vuc' => 'SEOUL', 'ten_khu_vuc' => 'Seoul'],
            ['id' => 2, 'ma_khu_vuc' => 'BUSAN', 'ten_khu_vuc' => 'Busan'],
            ['id' => 3, 'ma_khu_vuc' => 'PRIVATE', 'ten_khu_vuc' => 'Private'],
        ]);
        DB::table('he_du_hoc')->insert([
            ['id' => 1, 'ma_he' => 'D2-2', 'ten_he' => 'Đại học', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 2, 'ma_he' => 'D4-1', 'ten_he' => 'Hệ tiếng', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 3, 'ma_he' => 'D2', 'ten_he' => 'Hệ cũ', 'trang_thai' => 'NGUNG_HOAT_DONG'],
        ]);
        DB::table('nganh_hoc')->insert([
            ['id' => 1, 'ma_nganh' => 'CNTT', 'ten_nganh' => 'Công nghệ thông tin', 'trang_thai' => 'HOAT_DONG'],
            ['id' => 2, 'ma_nganh' => 'OLD', 'ten_nganh' => 'Ngành cũ', 'trang_thai' => 'NGUNG_HOAT_DONG'],
        ]);
        foreach (['CONG_KHAI', 'CONG_KHAI', 'NHAP', 'AN'] as $i => $status) {
            Truong::create(['ma_truong' => 'TEST'.($i + 1), 'ten_truong' => 'Trường '.($i + 1),
                'ten_tieng_han' => '한국 '.($i + 1), 'ten_tieng_anh' => $i === 0 ? 'Test University One' : null,
                'khu_vuc_id' => $i < 2 ? $i + 1 : 3,
                'trang_thai' => $status, 'dia_chi' => "Cơ sở chính\nCơ sở hai", 'hinh_anh' => 'truong/test.png',
                'gioi_thieu' => 'Giới thiệu', 'thong_tin_ky_tuc_xa' => 'Ký túc xá',
                'website' => $i === 1 ? null : 'https://example.edu']);
        }
    }

    private function program(array $data = []): ChuongTrinhTruong
    {
        $n = ChuongTrinhTruong::count() + 1;

        return ChuongTrinhTruong::create(array_replace(['ma_chuong_trinh' => 'CT'.$n, 'ten_chuong_trinh' => 'Chương trình '.$n,
            'truong_id' => 1, 'he_du_hoc_id' => 1, 'nam_tuyen_sinh' => 2026 + $n, 'thang_nhap_hoc' => 3,
            'trang_thai' => 'CONG_KHAI', 'nguon_du_lieu' => 'Internal source', 'ngay_xac_minh' => '2026-10-01'], $data));
    }

    public function test_guest_list_only_contains_public_schools_and_public_region_choices(): void
    {
        $response = $this->getJson('/api/public/truong')->assertOk()->assertJsonPath('success', true)
            ->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.items.0.id', 1)
            ->assertJsonPath('data.items.0.ten_tieng_anh', 'Test University One')
            ->assertJsonPath('data.items.0.website', 'https://example.edu')
            ->assertJsonPath('data.items.1.id', 2)->assertJsonPath('data.items.1.ten_tieng_anh', null)
            ->assertJsonPath('data.items.1.website', null)->assertJsonCount(2, 'data.khu_vuc');
        $this->assertEqualsCanonicalizing([1, 2], array_column($response->json('data.khu_vuc'), 'id'));
        $this->assertArrayNotHasKey('chuong_trinh', $response->json('data.items.0'));
        $this->getJson('/api/public/truong?trang_thai=AN')->assertJsonPath('data.pagination.total', 2);
    }

    public function test_search_region_filter_and_pagination_are_combined_without_leaking_hidden_schools(): void
    {
        $this->getJson('/api/public/truong?'.http_build_query(['search' => 'Trường 1', 'khu_vuc_id' => 1]))
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', 1);
        $this->getJson('/api/public/truong?'.http_build_query(['search' => '한국 2']))
            ->assertOk()->assertJsonPath('data.items.0.id', 2);
        $this->getJson('/api/public/truong?'.http_build_query(['search' => 'Test University One']))
            ->assertOk()->assertJsonPath('data.items.0.id', 1);
        $this->getJson('/api/public/truong?khu_vuc_id=2')->assertJsonPath('data.pagination.total', 1);
        $this->getJson('/api/public/truong?khu_vuc_id=3')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/public/truong?search=%25')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/public/truong?search=missing')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/public/truong?per_page=1&page=2')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', 2)
            ->assertJsonPath('data.pagination.current_page', 2)->assertJsonPath('data.pagination.last_page', 2);
        $this->getJson('/api/public/truong?page=0&per_page=101&khu_vuc_id=abc')
            ->assertUnprocessable()->assertJsonValidationErrors(['page', 'per_page', 'khu_vuc_id']);
    }

    public function test_guest_detail_only_contains_public_programs_and_safe_fields(): void
    {
        $public = $this->program();
        $this->program(['trang_thai' => 'NHAP']);
        $this->program(['trang_thai' => 'AN']);
        $this->program(['truong_id' => 2]);
        $response = $this->getJson('/api/public/truong/1')->assertOk()
            ->assertJsonPath('data.dia_chi', "Cơ sở chính\nCơ sở hai")
            ->assertJsonPath('data.ten_tieng_anh', 'Test University One')
            ->assertJsonPath('data.website', 'https://example.edu')
            ->assertJsonPath('data.hinh_anh_url', Storage::disk('public')->url('truong/test.png'))
            ->assertJsonPath('data.gioi_thieu', 'Giới thiệu')->assertJsonPath('data.thong_tin_ky_tuc_xa', 'Ký túc xá')
            ->assertJsonCount(1, 'data.chuong_trinh')->assertJsonPath('data.chuong_trinh.0.id', $public->id);
        foreach (['da_xac_minh_day_du', 'can_danh_gia_thu_cong', 'nguon_du_lieu', 'ngay_xac_minh', 'co_ho_so', 'trang_thai', 'created_at', 'updated_at'] as $field) {
            $this->assertArrayNotHasKey($field, $response->json('data.chuong_trinh.0'));
        }
        foreach ([3, 4, 999] as $id) {
            $this->getJson('/api/public/truong/'.$id)->assertNotFound();
        }
    }

    public function test_null_zero_and_fee_bounds_are_preserved(): void
    {
        $unknown = $this->program();
        $zero = $this->program(['topik_toi_thieu' => 0, 'hoc_phi_tu' => 0, 'hoc_phi_den' => 0, 'don_vi_tien' => 'KRW', 'chu_ky_hoc_phi' => 'HOC_KY']);
        $from = $this->program(['topik_toi_thieu' => 3, 'hoc_phi_tu' => 3000000, 'don_vi_tien' => 'KRW', 'chu_ky_hoc_phi' => 'HOC_KY']);
        $to = $this->program(['hoc_phi_den' => 3500000, 'don_vi_tien' => 'KRW', 'chu_ky_hoc_phi' => 'HOC_KY']);
        $items = collect($this->getJson('/api/public/truong/1')->assertOk()->json('data.chuong_trinh'))->keyBy('id');
        foreach (['topik_toi_thieu', 'hoc_phi_tu', 'hoc_phi_den', 'gpa_toi_thieu', 'thang_diem_gpa'] as $field) {
            $this->assertNull($items[$unknown->id][$field]);
        }
        $this->assertSame(0, $items[$zero->id]['topik_toi_thieu']);
        $this->assertSame('0.00', $items[$zero->id]['hoc_phi_tu']);
        $this->assertSame('0.00', $items[$zero->id]['hoc_phi_den']);
        $this->assertSame(3, $items[$from->id]['topik_toi_thieu']);
        $this->assertSame('3000000.00', $items[$from->id]['hoc_phi_tu']);
        $this->assertNull($items[$from->id]['hoc_phi_den']);
        $this->assertNull($items[$to->id]['hoc_phi_tu']);
        $this->assertSame('3500000.00', $items[$to->id]['hoc_phi_den']);
    }

    public function test_industries_follow_exact_pivot_including_legacy_and_empty_programs(): void
    {
        $linked = $this->program(['he_du_hoc_id' => 3]);
        $linked->nganhHoc()->sync([1, 2]);
        $empty = $this->program();
        $language = $this->program(['he_du_hoc_id' => 2]);
        $items = collect($this->getJson('/api/public/truong/1')->assertOk()->json('data.chuong_trinh'))->keyBy('id');
        $this->assertSame('D2', $items[$linked->id]['he_du_hoc']['ma_he']);
        $this->assertSame([1, 2], array_column($items[$linked->id]['nganh_hoc'], 'id'));
        $this->assertSame('Ngành cũ', $items[$linked->id]['nganh_hoc'][1]['ten_nganh']);
        $this->assertSame([], $items[$empty->id]['nganh_hoc']);
        $this->assertSame([], $items[$language->id]['nganh_hoc']);
        $this->assertNull($items[$language->id]['topik_toi_thieu']);
    }

    public function test_empty_public_catalog_and_school_without_public_programs_are_valid(): void
    {
        $this->getJson('/api/public/truong/1')->assertOk()->assertJsonCount(0, 'data.chuong_trinh');
        Truong::query()->update(['trang_thai' => 'AN']);
        $this->getJson('/api/public/truong')->assertOk()->assertJsonCount(0, 'data.items')
            ->assertJsonCount(0, 'data.khu_vuc')->assertJsonPath('data.pagination.total', 0);
    }
}
