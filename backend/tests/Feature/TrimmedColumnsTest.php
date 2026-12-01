<?php
namespace Tests\Feature;

use App\Models\GiayToHoSo;
use App\Support\TiepNhanGiayTo;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BatchDocumentsTestCase;

class TrimmedColumnsTest extends BatchDocumentsTestCase
{
    public function test_api_keeps_config_rules_without_retired_document_columns(): void
    {
        foreach (['duong_dan_file','can_dich_thuat','can_cong_chung','cau_hinh_ban_giay_luc'] as $column) {
            $this->assertFalse(Schema::hasColumn('giay_to_ho_so', $column));
        }
        foreach (GiayToHoSo::with('loaiGiayTo')->get() as $doc) {
            $rule = config('buoc03.quy_dinh.'.$doc->loaiGiayTo->ma_loai);
            $this->api('GET', '/'.$doc->id, [], $this->student)->assertOk()
                ->assertJsonPath('data.tiep_nhan.can_dich_thuat', $rule['dich_thuat'])
                ->assertJsonPath('data.tiep_nhan.can_cong_chung', $rule['cong_chung'])
                ->assertJsonPath('data.can_ra_soat_file_cu', false);
        }
        config(['buoc03.quy_dinh' => []]);
        $this->assertSame(['can_dich_thuat'=>null,'can_cong_chung'=>null], TiepNhanGiayTo::rules(GiayToHoSo::find(1)));
    }

    public function test_stage_seeder_creates_all_stages_without_retired_columns(): void
    {
        $this->assertFalse(Schema::hasColumn('giai_doan_ho_so', 'mo_ta'));
        $this->assertFalse(Schema::hasColumn('giai_doan_ho_so', 'trang_thai'));
        $this->seed(\Database\Seeders\GiaiDoanHoSoSeeder::class);
        $this->assertDatabaseCount('giai_doan_ho_so', 18);
        $this->assertTrue(Schema::hasColumns('ho_so_du_hoc', ['chot_giay_to_luc','nguoi_chot_giay_to_id']));
    }
}
