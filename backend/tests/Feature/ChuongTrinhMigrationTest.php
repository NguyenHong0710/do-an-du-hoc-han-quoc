<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\Support\HocSinhSqliteSchema;
use Tests\Support\TruongSqliteSchema;
use Tests\TestCase;

class ChuongTrinhMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['2026_09_18_000001_create_nguoi_dung_table.php', '2026_09_18_000002_create_khu_vuc_table.php',
            '2026_09_18_000003_create_he_du_hoc_table.php', '2026_09_18_000004_create_nganh_hoc_table.php',
            '2026_09_18_000005_create_nhan_vien_table.php', '2026_09_18_000007_create_truong_table.php'] as $file) {
            (require database_path('migrations/'.$file))->up();
        }
        HocSinhSqliteSchema::create();
        TruongSqliteSchema::createCheckedTable('chuong_trinh_truong', '2026_09_18_000008_create_chuong_trinh_truong_table.php');
        DB::table('khu_vuc')->insert(['id' => 1, 'ma_khu_vuc' => 'TEST', 'ten_khu_vuc' => 'Test']);
        DB::table('truong')->insert(['id' => 1, 'ma_truong' => 'TEST', 'ten_truong' => 'Test', 'khu_vuc_id' => 1]);
        DB::table('he_du_hoc')->insert([
            ['id' => 1, 'ma_he' => 'D4-1', 'ten_he' => 'Hệ tiếng'],
            ['id' => 2, 'ma_he' => 'D2', 'ten_he' => 'Hệ chuyên ngành'],
        ]);
        DB::table('nganh_hoc')->insert([
            ['id' => 1, 'ma_nganh' => 'A', 'ten_nganh' => 'A'], ['id' => 2, 'ma_nganh' => 'B', 'ten_nganh' => 'B'],
        ]);
        foreach ([[1, null, 0], [1, null, null], [2, 1, 3500000], [2, 2, 2800000]] as $i => [$system, $industry, $fee]) {
            DB::table('chuong_trinh_truong')->insert(['id' => $i + 1, 'ma_chuong_trinh' => 'TEST'.$i,
                'ten_chuong_trinh' => 'Test', 'truong_id' => 1, 'he_du_hoc_id' => $system, 'nganh_hoc_id' => $industry,
                'nam_tuyen_sinh' => 2027, 'thang_nhap_hoc' => $i + 1, 'hoc_phi' => $fee,
                'don_vi_tien' => $fee === null ? null : 'KRW', 'chu_ky_hoc_phi' => $fee === null ? null : 'HOC_KY']);
        }
    }

    private function migration(string $name): object
    {
        return require database_path('migrations/2026_10_05_'.$name.'.php');
    }

    private function refuses(callable $action, string $message): void
    {
        try {
            $action();
            $this->fail('Expected migration to refuse unsafe data conversion.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    public function test_expand_preserves_every_legacy_value_and_validates_before_contract(): void
    {
        $before = DB::table('chuong_trinh_truong')->orderBy('id')->get();
        $expand = $this->migration('000001_expand_chuong_trinh_nganh_and_hoc_phi');
        $contract = $this->migration('000002_contract_chuong_trinh_nganh_and_hoc_phi');
        $expand->up();
        $contract->validateBackfill();
        $contract->validateRollback();
        $this->assertDatabaseCount('chuong_trinh_truong', 4);
        $this->assertDatabaseCount('chuong_trinh_nganh', 2);
        foreach ($before as $old) {
            $new = (array) DB::table('chuong_trinh_truong')->find($old->id);
            $this->assertSame($old->hoc_phi, $new['hoc_phi_tu']);
            $this->assertSame($old->hoc_phi, $new['hoc_phi_den']);
            unset($new['hoc_phi_tu'], $new['hoc_phi_den']);
            $this->assertSame((array) $old, $new);
            if ($old->nganh_hoc_id !== null) {
                $this->assertDatabaseHas('chuong_trinh_nganh', ['chuong_trinh_truong_id' => $old->id, 'nganh_hoc_id' => $old->nganh_hoc_id]);
            }
        }
        DB::table('chuong_trinh_truong')->where('id', 1)->update(['hoc_phi_tu' => null]);
        $this->refuses(fn () => $contract->validateBackfill(), 'Học phí backfill');
        $this->refuses(fn () => $contract->validateRollback(), 'chỉ có một đầu');
        $this->refuses(fn () => $expand->down(), 'Học phí mới không khớp');
        DB::table('chuong_trinh_truong')->where('id', 1)->update(['hoc_phi_tu' => 0]);
        DB::table('chuong_trinh_nganh')->insert(['chuong_trinh_truong_id' => 3, 'nganh_hoc_id' => 2]);
        $this->refuses(fn () => $contract->validateRollback(), 'nhiều ngành');
        $this->refuses(fn () => $contract->validateBackfill(), 'Số liên kết');
        $this->refuses(fn () => $expand->down(), 'Liên kết ngành mới');
        DB::table('chuong_trinh_nganh')->where('chuong_trinh_truong_id', 3)->where('nganh_hoc_id', 2)->delete();
        $expand->down();
        $this->assertFalse(Schema::hasTable('chuong_trinh_nganh'));
        $this->assertSame($before->toJson(), DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson());
    }

    public function test_expand_stops_on_duplicate_intakes_before_creating_any_structure(): void
    {
        DB::table('chuong_trinh_truong')->where('id', 4)->update(['thang_nhap_hoc' => 3]);
        $this->refuses(fn () => $this->migration('000001_expand_chuong_trinh_nganh_and_hoc_phi')->up(), 'Trùng trường/hệ/năm/tháng');
        $this->assertFalse(Schema::hasTable('chuong_trinh_nganh'));
        $this->assertFalse(Schema::hasColumn('chuong_trinh_truong', 'hoc_phi_tu'));
    }

    public function test_system_data_migration_preserves_legacy_references_and_guards_rollback(): void
    {
        $migration = $this->migration('000003_add_specific_he_du_hoc');
        $before = DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson();
        $migration->up();
        $this->assertDatabaseCount('he_du_hoc', 5);
        $this->assertDatabaseHas('he_du_hoc', ['id' => 1, 'ma_he' => 'D4-1', 'trang_thai' => 'HOAT_DONG']);
        $this->assertDatabaseHas('he_du_hoc', ['id' => 2, 'ma_he' => 'D2', 'trang_thai' => 'NGUNG_HOAT_DONG']);
        foreach (['D2-1' => 'Cao đẳng', 'D2-2' => 'Đại học', 'D2-3' => 'Thạc sĩ'] as $code => $name) {
            $this->assertDatabaseHas('he_du_hoc', ['ma_he' => $code, 'ten_he' => $name, 'trang_thai' => 'HOAT_DONG']);
        }
        $this->assertSame($before, DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson());
        $newSystem = DB::table('he_du_hoc')->where('ma_he', 'D2-2')->value('id');
        DB::table('chuong_trinh_truong')->where('id', 3)->update(['he_du_hoc_id' => $newSystem]);
        $this->refuses(fn () => $migration->down(), 'đã có tham chiếu');
        $this->assertDatabaseCount('he_du_hoc', 5);
        DB::table('chuong_trinh_truong')->where('id', 3)->update(['he_du_hoc_id' => 2]);
        $migration->down();
        $this->assertDatabaseCount('he_du_hoc', 2);
        $this->assertDatabaseHas('he_du_hoc', ['id' => 2, 'trang_thai' => 'HOAT_DONG']);
        $this->assertSame($before, DB::table('chuong_trinh_truong')->orderBy('id')->get()->toJson());
    }
}
