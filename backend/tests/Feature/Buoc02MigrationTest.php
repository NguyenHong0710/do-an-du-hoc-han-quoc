<?php
namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Support\Buoc02;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TiepNhanTestCase;

class Buoc02MigrationTest extends TiepNhanTestCase
{
    public function test_additive_migration_preserves_legacy_data_and_adds_exactly_ten_columns(): void
    {
        $this->create(1)->assertCreated();$this->create(2)->assertCreated();
        DangKyTruong::where('chuong_trinh_truong_id',1)->update(['trang_thai'=>'DA_NOP','ngay_nop'=>now()->subDay()]);
        $this->stage('TU_VAN_CHON_TRUONG')->assertOk();
        $tables=Schema::getTableListing();sort($tables);
        $before=[];
        foreach(['dang_ky_truong','ho_so_du_hoc','lich_su_tien_do_ho_so'] as $table){
            $columns=Schema::getColumnListing($table);
            $before[$table]=['columns'=>$columns,'data'=>DB::table($table)->orderBy('id')->get($columns)->toJson()];
        }
        $migration=require database_path('migrations/2026_10_23_000001_add_school_choice_workflow.php');
        $migration->up();$added=0;
        foreach($before as $table=>$snapshot){
            $this->assertSame($snapshot['data'],DB::table($table)->orderBy('id')->get($snapshot['columns'])->toJson());
            $count=count(array_diff(Schema::getColumnListing($table),$snapshot['columns']));
            $this->assertSame(match($table){'dang_ky_truong'=>6,'ho_so_du_hoc'=>1,default=>3},$count);$added+=$count;
        }
        $after=Schema::getTableListing();sort($after);$this->assertSame($tables,$after);$this->assertSame(10,$added);
        $this->assertTrue(Buoc02::ready());
        $this->assertSame(0,DangKyTruong::whereNotNull('trang_thai_phe_duyet')->count());
        $this->assertSame(0,DangKyTruong::whereNotNull('thu_tu_uu_tien')->count());
        $this->assertSame(1,(int)$this->file->fresh()->gioi_han_truong_dang_nop);
        $this->assertSame('PROCESSING',Buoc02::state($this->file));
        try{$migration->down();$this->fail('Destructive rollback must not run');}
        catch(\RuntimeException $e){$this->assertStringContainsString('Không tự rollback',$e->getMessage());}
        $this->assertTrue(Buoc02::ready());
    }

    public function test_incomplete_schema_is_read_only_and_never_auto_migrated(): void
    {
        $this->api('GET','/ho-so-du-hoc/1/buoc-02',[],$this->student)->assertOk()->assertJsonPath('data.san_sang',false);
        $this->api('PATCH','/ho-so-du-hoc/1/buoc-02',['thao_tac'=>'LUU','phien_ban'=>0,'chuong_trinh_ids'=>[1]],$this->student)->assertStatus(503);
        $this->assertFalse(Schema::hasColumn('dang_ky_truong','thu_tu_uu_tien'));
        (require database_path('migrations/2026_10_23_000001_add_school_choice_workflow.php'))->up();
        Schema::table('lich_su_tien_do_ho_so',fn($t)=>$t->dropColumn('su_kien'));
        $this->assertFalse(Buoc02::ready());
        $this->api('PATCH','/ho-so-du-hoc/1/buoc-02',['thao_tac'=>'LUU','phien_ban'=>0,'chuong_trinh_ids'=>[1]],$this->student)->assertStatus(503);
        $this->assertDatabaseCount('dang_ky_truong',0);
    }
}
