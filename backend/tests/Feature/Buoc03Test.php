<?php
namespace Tests\Feature;
use App\Support\QuyTrinhBuoc03;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
class Buoc03Test extends \Tests\Support\TiepNhanTestCase
{
    public function test_official_hp_type_rules_are_shared_and_do_not_use_old_per_dossier_flags(): void
    {
        $policy = require config_path('buoc03.php'); config(['buoc03' => $policy]);
        $this->assertCount(10, $policy['quy_dinh']);
        foreach ($policy['quy_dinh'] as $code => $rule) {
            DB::table('loai_giay_to')->where('id', 1)->update(['ma_loai' => $code]);
            $this->doc->forceFill(['can_dich_thuat' => !$rule['dich_thuat'], 'can_cong_chung' => !$rule['cong_chung']])->save();
            $result = \App\Support\TiepNhanGiayTo::rules($this->doc->fresh());
            $expected = !in_array($code, ['HO_CHIEU','CHUNG_CHI_TOPIK','CHUNG_MINH_TAI_CHINH'], true);
            $this->assertSame($expected, $result['can_dich_thuat']); $this->assertSame($expected, $result['can_cong_chung']);
        }
        $this->choose(true, null, ['so_ban_can_nop' => 0])->assertUnprocessable();
    }
    public function test_pending_intake_schema_keeps_reads_and_rejects_writes_before_storing_files(): void
    {
        $this->choose()->assertOk();
        Schema::table('giay_to_ho_so',fn($t)=>$t->dropColumn('so_ban_da_nhan'));
        $this->api('GET',$this->base().'/quy-trinh-buoc-03',[],$this->student)->assertOk()->assertJsonPath('data.san_sang',false);
        $this->api('GET',$this->base(),[],$this->student)->assertOk()->assertJsonCount(1,'data.items');
        $this->api('POST',$this->base().'/'.$this->doc->id.'/phien-ban',['file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\nTest"),'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id')],$this->student)->assertStatus(503);
        $this->receive()->assertStatus(503); $this->stage('NOP_HO_SO_TRUONG','PROCESSING')->assertStatus(503);
        $this->assertDatabaseCount('phien_ban_giay_to',0); $this->assertDatabaseCount('lich_su_giay_to',1);
    }
    public function test_all_step_four_entry_points_reject_incomplete_step_three_without_writes(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        $row = \App\Models\DangKyTruong::findOrFail($id); $path = $this->path().'/'.$id;
        $this->stage('NOP_HO_SO_TRUONG','PROCESSING')->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->api('PATCH', $path.'/ghi-nhan', ['trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP',
            'phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),'ngay_nop'=>now()->format('Y-m-d\TH:i:sP')], $this->staff)
            ->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $review = $this->api('GET',$path.'/lan-nop/ra-soat',[],$this->staff)->assertOk()->json('data');
        $this->assertFalse($review['du_dieu_kien']);
        $this->api('POST',$path.'/lan-nop',['loai'=>'LAN_DAU','ma_ra_soat'=>$review['ma_ra_soat'],
            'ma_chong_trung'=>(string)\Illuminate\Support\Str::uuid(),'nop_luc'=>now()->format('Y-m-d\TH:i:sP'),'xac_nhan_nop_thuc_te'=>true],$this->staff)
            ->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->assertSame('CHUAN_BI',$row->fresh()->trang_thai); $this->assertDatabaseCount('lan_nop_ho_so_truong',0);
        $this->assertDatabaseCount('lich_su_dang_ky_truong',1); $this->assertDatabaseCount('lich_su_tien_do_ho_so',0);
    }
    public function test_scan_and_paper_are_independent_and_translation_requires_valid_physical_copies():void
    {
        config(['buoc03.quy_dinh.TUY_CHON'=>['dich_thuat'=>true,'cong_chung'=>true]]);
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->approvedFile();
        $this->edit(['thao_tac'=>'DICH_THUAT','trang_thai'=>'PROCESSING'])->assertUnprocessable();
        $this->requestPaper()->assertOk();$this->receive(1,true)->assertOk();$this->edit(['thao_tac'=>'DICH_THUAT','trang_thai'=>'COMPLETED'])->assertUnprocessable();
        $this->receive(3,false)->assertOk();$this->edit(['thao_tac'=>'DICH_THUAT','trang_thai'=>'PROCESSING'])->assertUnprocessable();
        $this->receive(3,true)->assertOk();$this->edit(['thao_tac'=>'CONG_CHUNG','trang_thai'=>'PROCESSING'])->assertUnprocessable();
        $this->edit(['thao_tac'=>'DICH_THUAT','trang_thai'=>'PROCESSING'])->assertOk();$this->edit(['thao_tac'=>'DICH_THUAT','trang_thai'=>'COMPLETED'])->assertOk();
        $this->edit(['thao_tac'=>'CONG_CHUNG','trang_thai'=>'COMPLETED'])->assertOk();
        $this->assertSame('COMPLETED',$this->doc->fresh()->trang_thai);$this->assertSame(3,$this->doc->fresh()->so_ban_da_nhan);
        $this->assertDatabaseCount('ban_giay_ho_so',0);
    }
    public function test_type_rules_cannot_be_overridden_per_student_and_unknown_rules_do_not_guess():void
    {
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();
        $this->edit(['thao_tac'=>'DICH_THUAT','trang_thai'=>'PROCESSING'])->assertUnprocessable();
        $this->edit(['thao_tac'=>'CAU_HINH','can_dich_thuat'=>true])->assertUnprocessable();
        $this->edit(['thao_tac'=>'NHAN_BAN','so_ban_da_nhan'=>3,'ban_giay_hop_le'=>true,'loai_ban'=>'Bản gốc'])->assertUnprocessable();
        config(['buoc03.quy_dinh'=>[]]);$this->assertNull($this->review()['items'][0]['can_dich_thuat']);$this->stage('HOAN_THIEN_HO_SO')->assertUnprocessable();
    }
    public function test_receipts_preserve_files_and_legacy_multi_type_data_without_inferring_totals():void
    {
        $this->doc->banGiay()->createMany([['loai_ban'=>'Bản công chứng','so_can_nop'=>3,'so_da_nhan'=>3],['loai_ban'=>'Bản dịch','so_can_nop'=>3,'so_da_nhan'=>null]]);
        $old=$this->doc->banGiay()->get()->toJson();$paper=\App\Support\TiepNhanGiayTo::paper($this->doc->fresh());$this->assertTrue($paper['can_ra_soat_ban_cu']);$this->assertNull($paper['so_ban_da_nhan']);
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->requestPaper()->assertOk();$this->assertSame($old,$this->doc->banGiay()->get()->toJson());$this->assertTrue($this->doc->fresh()->ban_giay_hop_le);
    }
    public function test_only_complete_academic_pair_can_be_stamped_yellow_before_purple():void
    {
        $this->prepareAcademic();$this->stage('XIN_TEM_TIM')->assertUnprocessable();$this->stage('XIN_TEM_VANG')->assertOk();$this->stage('XIN_TEM_TIM')->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        $this->assertTrue($this->review()['hoan_thanh']);$this->stage('NOP_HO_SO_TRUONG','PROCESSING')->assertStatus(503); // B02 migration is intentionally absent.
        $history=DB::table('lich_su_giay_to')->count();
        $this->receive(1)->assertUnprocessable();$this->receive(3)->assertUnprocessable();
        $this->assertTrue($this->review()['hoan_thanh']);$this->assertSame($history,DB::table('lich_su_giay_to')->count());
        $this->assertDatabaseCount('lich_su_tien_do_ho_so',3);
        $this->file->giayToHoSo()->update(['thuoc_bo_tem'=>false]);
        $this->assertNotSame('NOT_APPLICABLE',$this->review()['buoc']['XIN_TEM_VANG']['trang_thai']);
        $this->assertFalse($this->review()['hoan_thanh']);
    }
    public function test_wrong_legacy_stamp_is_reported_and_never_auto_repaired():void
    {
        DB::table('loai_giay_to')->where('id',1)->update(['ma_loai'=>'CCCD']);$this->doc->forceFill(['thuoc_bo_tem'=>true])->save();$this->choose()->assertOk();
        $this->assertTrue($this->review()['items'][0]['canh_bao_tem_cu']);$this->assertFalse($this->review()['items'][0]['thuoc_bo_tem']);$this->stamp()->assertUnprocessable();$this->assertTrue($this->doc->fresh()->thuoc_bo_tem);
    }
    public function test_permissions_closed_dossier_and_stale_receipt_are_enforced():void
    {
        $this->choose()->assertOk();$this->readyPaper();$this->receive(1,true,$this->student)->assertForbidden();$this->receive(1,true,$this->account('STAFF'))->assertNotFound();$this->receive(1,true,$this->admin)->assertOk();
        $this->edit(['thao_tac'=>'NHAN_BAN','so_ban_da_nhan'=>3,'ban_giay_hop_le'=>true,'phien_ban_cap_nhat'=>0])->assertConflict();
        $this->file->update(['trang_thai'=>'DA_DONG']);$this->receive(3,true,$this->admin)->assertConflict();$this->requestDoc(null,$this->admin)->assertConflict();
    }
    public function test_replacement_keeps_receipt_history_and_invalidates_processing_and_completion():void
    {
        $this->prepareAcademic();foreach(QuyTrinhBuoc03::MANUAL as $code)$this->stage($code)->assertOk();$this->approvedFile();
        $this->assertFalse($this->review()['hoan_thanh']);$this->assertTrue($this->review()['items'][0]['can_ra_soat_xu_ly']);$this->assertSame('COMPLETED',$this->doc->fresh()->dich_thuat);$this->assertSame(3,$this->doc->fresh()->so_ban_da_nhan);$this->assertSame(2,$this->doc->phienBan()->count());
        $this->stage('XIN_TEM_TIM')->assertUnprocessable();
    }
    public function test_student_only_reads_saved_list_in_all_document_endpoints():void
    {
        $this->api('GET',$this->base(),[],$this->student)->assertJsonCount(0,'data.items');$this->choose()->assertOk();$this->requestDoc()->assertOk();$this->approvedFile();$version=$this->doc->fresh()->phien_ban_hien_tai_id;
        $this->choose(false)->assertOk();foreach(['','/phien-ban','/lich-su','/phien-ban/'.$version.'/file'] as $suffix)$this->api('GET',$this->base().'/'.$this->doc->id.$suffix,[],$this->student)->assertNotFound();
        $this->api('GET',$this->base().'/quy-trinh-buoc-03',[],$this->student)->assertJsonCount(0,'data.items');$this->assertSame(1,$this->doc->phienBan()->count());
    }
    public function test_completion_dates_and_partial_schema_remain_guarded():void
    {
        $this->prepareAcademic();$this->stage('XIN_TEM_VANG')->assertOk();$past=now()->subDay()->toIso8601String();$this->stage('XIN_TEM_TIM','COMPLETED',['ngay_bat_dau'=>$past])->assertUnprocessable();
        Schema::table('lich_su_giay_to',fn($t)=>$t->dropColumn('chi_tiet_truoc'));$this->assertFalse(QuyTrinhBuoc03::ready());$this->stage('NOP_HO_SO_TRUONG','PROCESSING')->assertStatus(503);
    }
    public function test_not_applicable_processing_is_skipped_and_empty_list_cannot_complete():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->approvedFile();$this->requestPaper()->assertOk();$this->receive()->assertOk();$this->assertSame('NOT_APPLICABLE',$this->review()['buoc']['DICH_THUAT_HO_SO']['trang_thai']);
        $this->stage('XIN_TEM_VANG')->assertUnprocessable();$this->stage('HOAN_THIEN_HO_SO')->assertUnprocessable();$this->choose(false)->assertOk();$this->assertFalse($this->review()['hoan_thanh']);
    }
}
