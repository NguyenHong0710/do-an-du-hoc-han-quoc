<?php
namespace Tests\Feature;
use App\Models\GiayToHoSo;
use App\Support\QuyTrinhBuoc03;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchDocumentsTestCase;

class BatchDocumentsRefinementTest extends BatchDocumentsTestCase
{
    public function test_legacy_confirmed_four_of_four_uses_receipt_history_without_rewriting_copy_rows(): void {
        DB::table('ban_giay_ho_so')->insert(['giay_to_ho_so_id'=>1,'loai_ban'=>'BAN_SAO_CONG_CHUNG','so_can_nop'=>4,'so_da_nhan'=>0,'ap_dung'=>true]);
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertOk();
        $copies=DB::table('ban_giay_ho_so')->get()->toJson();
        $this->api('PATCH','/1/buoc-03',['phien_ban_cap_nhat'=>$this->revision(1)['phien_ban_cap_nhat'],'thao_tac'=>'NHAN_BAN','so_ban_da_nhan'=>4,'ban_giay_hop_le'=>true,'noi_dung'=>'Đã đối chiếu 4/4 bản sao công chứng.'])->assertOk();
        $history=DB::table('lich_su_giay_to')->get()->toJson();
        foreach([$this->admin,$this->staff,$this->student] as $user){
            $this->api('GET','/1',[],$user)->assertOk()->assertJsonPath('data.tiep_nhan.so_ban_da_nhan',4)->assertJsonPath('data.tiep_nhan.so_ban_can_nop',4)
                ->assertJsonPath('data.tiep_nhan.trang_thai_ban_giay_hieu_luc','DA_NHAN_DU')->assertJsonPath('data.tiep_nhan.xac_nhan_theo_tong',true);
            $items=$this->api('GET','',[],$user)->assertOk()->json('data.items');$this->assertSame('DA_NHAN_DU',collect($items)->firstWhere('id',1)['tiep_nhan']['trang_thai_ban_giay_hieu_luc']);
            $work=$this->api('GET','/quy-trinh-buoc-03',[],$user)->assertOk()->json('data');$doc=collect($work['items'])->firstWhere('id',1);
            $this->assertTrue($doc['co_the_dich_cong_chung']);$this->assertSame('NOT_STARTED',$doc['dich_thuat_cong_chung']);$this->assertFalse($doc['hoan_thanh']);$this->assertFalse($work['hoan_thanh']);
        }
        $this->assertSame($copies,DB::table('ban_giay_ho_so')->get()->toJson());$this->assertSame($history,DB::table('lich_su_giay_to')->get()->toJson());
    }
    public function test_stamp_date_is_required_saved_exactly_and_history_survives_duplicate_requests(): void {
        $this->seedTimeline();
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([2,4]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([2,4]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2),$this->receipt(4,1)]])->assertOk();
        $this->assertSame('NOT_STARTED',QuyTrinhBuoc03::review($this->file)['buoc']['XIN_TEM_VANG']['trang_thai']);
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(2),$this->revision(4)],'trang_thai'=>'COMPLETED'])->assertOk();
        $state=QuyTrinhBuoc03::review($this->file);$this->assertSame([],$state['buoc']['XIN_TEM_VANG']['thieu']);$this->assertSame('NOT_STARTED',$state['buoc']['XIN_TEM_VANG']['trang_thai']);
        $input=['phien_ban'=>0,'trang_thai'=>'PROCESSING','ngay_bat_dau'=>null,'ngay_hoan_thanh'=>null,'ghi_chu'=>'Ghi chú tem','noi_dung_cong_khai'=>'HP đang xin tem.','ly_do_khong_ap_dung'=>null,'ly_do_thay_doi'=>null];
        $call=function($role,$id,$data){$this->app['auth']->forgetGuards();$token=app('tymon.jwt')->fromUser($role);return $this->json('PATCH','/api/ho-so-du-hoc/1/tien-do/'.$id,$data,['Authorization'=>'Bearer '.$token]);};
        $call($this->staff,116,$input)->assertStatus(422)->assertJsonValidationErrors('ngay_bat_dau');
        $date=now()->subDays(3)->startOfSecond();$input['ngay_bat_dau']=$date->toIso8601String();
        $call($this->student,116,$input)->assertForbidden();$call($this->otherStaff,116,$input)->assertNotFound();
        $call($this->staff,116,$input)->assertOk();
        $saved=\App\Models\TienDoHoSo::find(116);$this->assertSame($date->utc()->format('Y-m-d H:i:s'),$saved->ngay_bat_dau->format('Y-m-d H:i:s'));
        $this->assertSame('PROCESSING',$saved->trang_thai);$this->assertNull($saved->ngay_hoan_thanh);
        $this->assertSame($saved->ngay_bat_dau->format('Y-m-d H:i:s'),DB::table('lich_su_tien_do_ho_so')->where('tien_do_ho_so_id',116)->value('ngay_bat_dau_sau'));
        $call($this->staff,116,$input)->assertConflict();$this->assertSame(1,DB::table('lich_su_tien_do_ho_so')->count());
        $call($this->admin,115,$input)->assertStatus(422);
        $this->assertFalse(QuyTrinhBuoc03::review($this->file)['hoan_thanh']);
    }
}
