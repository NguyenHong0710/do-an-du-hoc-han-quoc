<?php

namespace Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TruongSqliteSchema;

class ChecklistMigrationTest extends \Tests\Support\Buoc03TestCase
{
    private function migration()
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        return require database_path('migrations/2026_10_21_000001_add_document_selection_and_notification_event.php');
    }

    protected function setUp(): void
    {
        parent::setUp();
        TruongSqliteSchema::createCheckedTable('thong_bao', '2026_09_18_000016_create_thong_bao_table.php');
    }

    private function snapshot(): array
    {
        $out = [];
        foreach (['ho_so_du_hoc', 'loai_giay_to', 'giay_to_ho_so', 'ban_giay_ho_so', 'lich_su_giay_to',
            'tien_do_ho_so', 'lich_su_tien_do_ho_so', 'thong_bao'] as $table) {
            $columns = array_diff(Schema::getColumnListing($table), ['yeu_cau_nop', 'lich_su_giay_to_id']);
            $out[$table] = DB::table($table)->select($columns)->orderBy('id')->get()->toJson();
        }
        return $out;
    }

    public function test_actual_migration_preserves_legacy_dossiers_cccd_configuration_and_notices(): void
    {
        // Representative old configuration, entirely synthetic and in RAM.
        DB::table('loai_giay_to')->where('id', 1)->update(['ma_loai' => 'CCCD']);
        $doc = $this->otherFile->giayToHoSo()->make(['loai_giay_to_id' => 1]);
        $doc->forceFill(['id' => 11, 'cau_hinh_ban_giay_luc' => now(), 'can_dich_thuat' => true,
            'can_cong_chung' => true, 'thuoc_bo_tem' => true, 'dich_thuat' => 'PROCESSING'])->save();
        DB::table('ban_giay_ho_so')->insert([
            ['giay_to_ho_so_id' => $doc->id, 'loai_ban' => 'Bản công chứng', 'so_can_nop' => 3, 'so_da_nhan' => 3],
            ['giay_to_ho_so_id' => $doc->id, 'loai_ban' => 'Bản dịch thuật', 'so_can_nop' => 3, 'so_da_nhan' => null],
        ]);
        foreach ([1, 2] as $id) DB::table('thong_bao')->insert(['nguoi_nhan_id' => $this->student->id,
            'tieu_de' => 'Thông báo cũ '.$id, 'noi_dung' => 'Giữ nguyên', 'ho_so_du_hoc_id' => $this->file->id]);
        $before = $this->snapshot();
        $migration = $this->migration();
        $migration->up();
        $this->assertSame($before, $this->snapshot());
        $this->assertSame(0, DB::table('giay_to_ho_so')->whereNotNull('yeu_cau_nop')->count());
        $this->assertSame(0, DB::table('thong_bao')->whereNotNull('lich_su_giay_to_id')->count());
        $this->assertTrue($doc->fresh()->thuoc_bo_tem);
        $this->assertNull($doc->banGiay()->where('loai_ban', 'Bản dịch thuật')->value('so_da_nhan'));
        // Clean down() is compiled with MySQL grammar in the offline audit.
        // SQLite cannot drop a named FK; do not rewrite the approved MariaDB DDL for this fixture.
    }

    public function test_actual_migration_enforces_event_fk_and_recipient_event_uniqueness(): void
    {
        $this->approvedFile();
        $event = $this->doc->lichSu()->latest('id')->first();
        $this->migration()->up();
        $values = ['nguoi_nhan_id' => $this->student->id, 'tieu_de' => 'Sự kiện', 'noi_dung' => 'Fixture',
            'ho_so_du_hoc_id' => $this->file->id, 'lich_su_giay_to_id' => $event->id];
        DB::table('thong_bao')->insert($values);
        $this->rejectQuery(fn () => DB::table('thong_bao')->insert($values));
        $this->rejectQuery(fn () => DB::table('thong_bao')->insert([...$values, 'lich_su_giay_to_id' => 999999]));
        $this->rejectQuery(fn () => DB::table('lich_su_giay_to')->where('id', $event->id)->delete());
        $this->rejectQuery(fn () => DB::table('lich_su_giay_to')->where('id', $event->id)->update(['id' => 999999]));
        DB::table('thong_bao')->insert([...$values, 'nguoi_nhan_id' => $this->staff->id]);
        $this->assertDatabaseCount('thong_bao', 2);
    }

    public function test_rollback_refuses_even_explicit_false_before_any_ddl(): void
    {
        $migration = $this->migration(); $migration->up();
        DB::table('giay_to_ho_so')->where('id', $this->doc->id)->update(['yeu_cau_nop' => false]);
        $this->rejectRollback($migration);
        $this->assertFalse($this->doc->fresh()->yeu_cau_nop);
    }

    public function test_rollback_refuses_linked_notice_even_without_a_selection(): void
    {
        $this->approvedFile();
        $migration = $this->migration(); $migration->up();
        DB::table('thong_bao')->insert(['nguoi_nhan_id' => $this->student->id, 'tieu_de' => 'Fixture', 'noi_dung' => 'Fixture',
            'lich_su_giay_to_id' => $this->doc->lichSu()->max('id')]);
        $this->rejectRollback($migration);
        $this->assertDatabaseCount('thong_bao', 1);
    }

    public function test_pending_schema_keeps_legacy_reads_but_rejects_checklist_writes(): void
    {
        $this->api('GET', $this->base(), [], $this->student)->assertOk()->assertJsonPath('data.items.0.checklist_san_sang', false);
        $this->api('GET', '/thong-bao', [], $this->student)->assertOk()->assertJsonPath('data.san_sang', false);
        $this->api('PATCH', $this->base().'/checklist', ['items' => [['id' => $this->doc->id,
            'phien_ban_cap_nhat' => 0, 'yeu_cau_nop' => true]]], $this->staff)->assertStatus(503);
        $this->assertDatabaseCount('lich_su_giay_to', 0);
        $this->assertDatabaseCount('thong_bao', 0);
    }

    private function rejectRollback($migration): void
    {
        $before = $this->snapshot();
        try { $migration->down(); $this->fail('Rollback must preserve used fields'); }
        catch (\RuntimeException $error) { $this->assertStringContainsString('Cannot remove', $error->getMessage()); }
        $this->assertTrue(Schema::hasColumn('giay_to_ho_so', 'yeu_cau_nop'));
        $this->assertTrue(Schema::hasColumn('thong_bao', 'lich_su_giay_to_id'));
        $this->assertSame($before, $this->snapshot());
    }

    private function rejectQuery(callable $query): void
    {
        try { $query(); $this->fail('Database constraint must reject this query'); }
        catch (QueryException $error) { $this->assertStringContainsString('constraint', strtolower($error->getMessage())); }
    }
}
