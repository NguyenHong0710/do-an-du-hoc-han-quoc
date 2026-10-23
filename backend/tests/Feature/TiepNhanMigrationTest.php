<?php
namespace Tests\Feature;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class TiepNhanMigrationTest extends \Tests\Support\Buoc03TestCase
{
    public function test_additive_migration_preserves_all_old_fields_and_clean_rollback():void
    {
        $this->doc->banGiay()->create(['loai_ban'=>'Bản công chứng','so_can_nop'=>3,'so_da_nhan'=>3]);
        $before=DB::table('giay_to_ho_so')->get()->map(fn($r)=>(array)$r)->all();$copies=DB::table('ban_giay_ho_so')->get()->toJson();
        $migration=require database_path('migrations/2026_10_22_000001_simplify_document_intake.php');$migration->up();
        foreach($before as $row){$after=(array)DB::table('giay_to_ho_so')->find($row['id']);foreach($row as $k=>$v)$this->assertEquals($v,$after[$k]);foreach(array_diff(array_keys($after),array_keys($row)) as $k)$this->assertNull($after[$k]);}
        $this->assertSame($copies,DB::table('ban_giay_ho_so')->get()->toJson());$migration->down();$this->assertFalse(Schema::hasColumn('giay_to_ho_so','so_ban_can_nop'));
    }
    public function test_rollback_refuses_used_nullable_fields_including_zero_and_false():void
    {
        $migration=require database_path('migrations/2026_10_22_000001_simplify_document_intake.php');$migration->up();
        DB::table('giay_to_ho_so')->where('id',$this->doc->id)->update(['so_ban_da_nhan'=>0,'ban_giay_hop_le'=>false]);
        try{$migration->down();$this->fail('Used intake fields must be preserved');}catch(\RuntimeException $e){$this->assertStringContainsString('Cannot remove',$e->getMessage());}
        $this->assertTrue(Schema::hasColumn('giay_to_ho_so','so_ban_da_nhan'));
    }
}
