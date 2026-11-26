<?php
namespace Tests\Feature;

use App\Models\GiayToHoSo;
use App\Models\TienDoHoSo;
use App\Models\DangKyTruong;
use App\Support\QuyTrinhBuoc03;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchoolJourneyTestCase;

class AutomaticDossierCompletionTest extends SchoolJourneyTestCase
{
    private function prepare(bool $extraMissing = false): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-11-20T12:00:00Z'));
        $ids = $extraMissing ? [1,2,4] : [2,4];
        $this->api('PATCH','/checklist',['items'=>GiayToHoSo::all()->map(fn($doc)=>[...$this->revision($doc->id),'yeu_cau_nop'=>in_array($doc->id,$ids,true)])->all()])->assertOk();
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([2,4]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([2,4]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2),$this->receipt(4,1)]])->assertOk();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(2),$this->revision(4)],'trang_thai'=>'COMPLETED'])->assertOk();
    }
    private function stamp(int $id, string $state = 'COMPLETED', $user = null, array $extra = [])
    {
        return $this->callApi('PATCH',"/api/ho-so-du-hoc/1/tien-do/$id",[
            'phien_ban'=>TienDoHoSo::findOrFail($id)->phien_ban,'trang_thai'=>$state,
            'ngay_bat_dau'=>now()->subHour()->toIso8601String(),'ngay_hoan_thanh'=>$state==='COMPLETED'?now()->toIso8601String():null,
            'noi_dung_cong_khai'=>'Kết quả tem đã kiểm tra.','ghi_chu'=>null,'ly_do_khong_ap_dung'=>null,'ly_do_thay_doi'=>null,...$extra,
        ],$user);
    }
    private function both(): void
    {
        $this->travel(1)->days();$this->stamp(116)->assertOk();
        $this->travel(1)->days();$this->stamp(115)->assertOk();
    }
    private function workflow(): array { return QuyTrinhBuoc03::review($this->file->fresh()); }
    public function test_missing_documents_and_yellow_before_purple_stay_enforced(): void
    {
        $this->stamp(116)->assertUnprocessable();$this->stamp(115)->assertUnprocessable();
        $this->assertFalse($this->workflow()['hoan_thanh']);
        $this->prepare();$this->stamp(115)->assertUnprocessable();
        $this->travel(1)->days();$this->stamp(116)->assertOk();
        $review=$this->workflow();$this->assertFalse($review['hoan_thanh']);
        $this->assertSame(['giay_to_day_du'=>true,'tem_vang_hop_le'=>true,'tem_tim_hop_le'=>false],$review['hoan_thien_tu_dong']);
        $this->event(1,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertUnprocessable();
    }
    public function test_two_stamps_do_not_complete_when_another_required_document_is_missing(): void
    {
        $this->prepare(true);$this->both();$review=$this->workflow();
        $this->assertFalse($review['hoan_thanh']);$this->assertFalse($review['hoan_thien_tu_dong']['giay_to_day_du']);
        $this->assertTrue($review['hoan_thien_tu_dong']['tem_tim_hop_le']);
        $this->event(1,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertUnprocessable();
    }
    public function test_both_stamps_cannot_bypass_unfinished_translation_of_required_non_stamp_paper(): void
    {
        $this->prepare(true);
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]])->assertOk();
        $this->both();
        $review=$this->workflow();
        $this->assertSame('COMPLETED',$review['buoc']['CHUAN_BI_GIAY_TO']['trang_thai']);
        $this->assertNotSame('COMPLETED',$review['buoc']['DICH_THUAT_HO_SO']['trang_thai']);
        $this->assertTrue($review['hoan_thien_tu_dong']['tem_vang_hop_le']);
        $this->assertTrue($review['hoan_thien_tu_dong']['tem_tim_hop_le']);
        foreach([$this->admin,$this->staff,$this->student] as $user){
            $this->api('GET','/quy-trinh-buoc-03',[],$user)->assertOk()->assertJsonPath('data.hoan_thanh',false);
            $timeline=$this->callApi('GET','/api/ho-so-du-hoc/1/tien-do',[],$user)->assertOk()->json('data');
            $step=collect($timeline['items'])->firstWhere('ma_giai_doan','CHUAN_BI_XU_LY_GIAY_TO');
            $this->assertNotSame('COMPLETED',$step['trang_thai_hieu_luc']);
            $this->assertNotSame('COMPLETED',collect($step['buoc_con'])->firstWhere('ma_giai_doan','HOAN_THIEN_HO_SO')['trang_thai_hieu_luc']);
        }
        $this->event(1,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertUnprocessable();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1)],'trang_thai'=>'COMPLETED'])->assertOk();
        foreach([$this->admin,$this->staff,$this->student] as $user){
            $this->api('GET','/quy-trinh-buoc-03',[],$user)->assertOk()->assertJsonPath('data.hoan_thanh',true)->assertJsonPath('data.buoc.HOAN_THIEN_HO_SO.trang_thai','COMPLETED');
            $timeline=$this->callApi('GET','/api/ho-so-du-hoc/1/tien-do',[],$user)->assertOk()->json('data');
            $step=collect($timeline['items'])->firstWhere('ma_giai_doan','CHUAN_BI_XU_LY_GIAY_TO');
            $this->assertSame('COMPLETED',$step['trang_thai_hieu_luc']);
        }
        $this->event(1,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertOk();
    }
    public function test_completion_is_automatic_shared_and_read_only_with_no_manual_final_write(): void
    {
        $this->prepare();$this->both();$before=DB::table('tien_do_ho_so')->get()->toJson();$history=DB::table('lich_su_tien_do_ho_so')->get()->toJson();
        foreach([$this->admin,$this->staff,$this->student] as $user){
            $review=$this->api('GET','/quy-trinh-buoc-03',[],$user)->assertOk()->json('data');
            $this->assertTrue($review['hoan_thanh']);$this->assertSame('COMPLETED',$review['buoc']['HOAN_THIEN_HO_SO']['trang_thai']);
            $timeline=$this->callApi('GET','/api/ho-so-du-hoc/1/tien-do',[],$user)->assertOk()->json('data');
            $step=collect($timeline['items'])->firstWhere('ma_giai_doan','CHUAN_BI_XU_LY_GIAY_TO');
            $this->assertSame('COMPLETED',$step['trang_thai_hieu_luc']);
            $final=collect($step['buoc_con'])->firstWhere('ma_giai_doan','HOAN_THIEN_HO_SO');
            $this->assertFalse($final['can_cap_nhat']);$this->assertSame($review['buoc']['HOAN_THIEN_HO_SO']['ngay_hoan_thanh'],$final['ngay_hoan_thanh']);
        }
        $this->assertSame($before,DB::table('tien_do_ho_so')->get()->toJson());$this->assertSame($history,DB::table('lich_su_tien_do_ho_so')->get()->toJson());
        $this->stamp(117)->assertUnprocessable();$this->stamp(117,'COMPLETED',$this->admin)->assertUnprocessable();
        $this->stamp(117,'COMPLETED',$this->student)->assertForbidden();$this->stamp(116,'PROCESSING',$this->otherStaff)->assertNotFound();
        $this->assertSame($before,DB::table('tien_do_ho_so')->get()->toJson());
    }
    public function test_submission_keeps_other_gates_and_history_survives_invalidated_documents(): void
    {
        $this->prepare();$this->both();
        $this->event(1,'NOP_HO_SO',['ngay'=>now()->subDays(5)->toIso8601String()])->assertUnprocessable();
        DangKyTruong::find(2)->forceFill(['trang_thai_phe_duyet'=>'CHO_DUYET'])->save();
        $this->event(2,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertStatus(409);
        $this->event(1,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertOk();
        $school=DB::table('dang_ky_truong')->get()->toJson();$history=DB::table('lich_su_dang_ky_truong')->get()->toJson();$stamps=DB::table('lich_su_tien_do_ho_so')->get()->toJson();
        $this->travel(1)->days();$this->api('POST','/tai-scan-theo-lo',$this->uploads([2]),$this->student)->assertCreated();
        $review=$this->workflow();$this->assertFalse($review['hoan_thanh']);$this->assertNull($review['buoc']['HOAN_THIEN_HO_SO']['ngay_hoan_thanh']);
        $this->event(3,'NOP_HO_SO',['ngay'=>now()->toIso8601String()])->assertUnprocessable();
        $this->assertSame($school,DB::table('dang_ky_truong')->get()->toJson());$this->assertSame($history,DB::table('lich_su_dang_ky_truong')->get()->toJson());$this->assertSame($stamps,DB::table('lich_su_tien_do_ho_so')->get()->toJson());
        $this->journey('GET','/quy-trinh')->assertOk()->assertJsonPath('data.buoc_03_hoan_thanh',false)->assertJsonPath('data.items.0.buoc.NOP_HO_SO_TRUONG.trang_thai','COMPLETED');
    }
    public function test_legacy_manual_final_fields_do_not_override_automatic_status_or_history(): void
    {
        $this->prepare();$this->both();
        DB::table('tien_do_ho_so')->where('id',117)->update(['trang_thai'=>'COMPLETED','ngay_bat_dau'=>null,'ngay_hoan_thanh'=>null]);
        $stored=TienDoHoSo::find(117)->getAttributes();
        $timeline=$this->callApi('GET','/api/ho-so-du-hoc/1/tien-do')->assertOk()->json('data');
        $step=collect($timeline['items'])->firstWhere('ma_giai_doan','CHUAN_BI_XU_LY_GIAY_TO');
        $this->assertSame('COMPLETED',$step['trang_thai_hieu_luc']);$this->assertTrue($step['du_lieu_hop_le']);
        $this->assertSame($stored,TienDoHoSo::find(117)->getAttributes());
    }
    public function test_reopening_yellow_invalidates_completion_without_destroying_purple_or_legacy_final(): void
    {
        $this->prepare();$this->both();
        // Existing manual evidence is retained, but cannot force derived completion.
        DB::table('tien_do_ho_so')->where('id',117)->update(['trang_thai'=>'COMPLETED','ngay_bat_dau'=>'2026-11-20 12:00:00','ngay_hoan_thanh'=>'2026-11-22 12:00:00','phien_ban'=>1]);
        DB::table('lich_su_tien_do_ho_so')->insert(['tien_do_ho_so_id'=>117,'ho_so_du_hoc_id'=>1,'phien_ban'=>1,'trang_thai_sau'=>'COMPLETED']);
        $oldFinal=TienDoHoSo::find(117)->getAttributes();$oldPurple=TienDoHoSo::find(115)->getAttributes();
        $this->stamp(116,'PROCESSING',null,['ly_do_thay_doi'=>'Rà soát lại kết quả tem vàng.'])->assertOk();
        $this->assertFalse($this->workflow()['hoan_thanh']);$this->assertSame($oldFinal,TienDoHoSo::find(117)->getAttributes());$this->assertSame($oldPurple,TienDoHoSo::find(115)->getAttributes());
        $this->assertSame(1,DB::table('lich_su_tien_do_ho_so')->where('tien_do_ho_so_id',117)->count());
    }
}
