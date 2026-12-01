<?php
namespace Tests\Feature;
use App\Models\GiayToHoSo;
use App\Support\TiepNhanGiayTo;
use Illuminate\Support\Facades\DB;
use Tests\Support\BatchDocumentsTestCase;

class BatchEligibilityTest extends BatchDocumentsTestCase
{
    private function snapshot(): array {
        $out=[];foreach(['giay_to_ho_so','ban_giay_ho_so','lich_su_giay_to','thong_bao'] as $table)$out[$table]=DB::table($table)->orderBy('id')->get()->toJson();return $out;
    }
    public function test_complete_receipt_rejected_for_admin_staff_and_mixed_batch_is_atomic():void {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]])->assertOk();
        $before=$this->snapshot();
        foreach([$this->admin,$this->staff] as $user){
            $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2),$this->receipt(1,2)]],$user)->assertUnprocessable()->assertJsonValidationErrors('items.1');
            $this->api('PATCH','/1/buoc-03',[...$this->revision(1),'thao_tac'=>'NHAN_BAN','so_ban_da_nhan'=>2,'ban_giay_hop_le'=>true,'noi_dung'=>'Lặp tiếp nhận'], $user)->assertUnprocessable();
            $this->assertSame($before,$this->snapshot());
        }
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2)]],$this->student)->assertForbidden();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,1)]])->assertOk();
        $this->assertFalse(TiepNhanGiayTo::paper(GiayToHoSo::find(2))['du_ban']);
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2)]],$this->admin)->assertOk();
        $this->assertTrue(TiepNhanGiayTo::paper(GiayToHoSo::find(2))['du_ban']);
    }
    public function test_explicit_invalid_receipt_is_rejected_and_pending_scan_is_not_locked():void {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        DB::table('giay_to_ho_so')->where('id',2)->update(['so_ban_can_nop'=>2,'so_ban_da_nhan'=>2,'ban_giay_hop_le'=>true]);
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2]))->assertOk();
        $item=$this->receipt(1,1);$item['ban_giay_hop_le']=false;
        $unchanged=$this->snapshot();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$item]])->assertUnprocessable()->assertJsonValidationErrors('items.0.ban_giay_hop_le');
        $this->assertSame($unchanged,$this->snapshot());
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]])->assertOk();
        $this->assertTrue(TiepNhanGiayTo::paper(GiayToHoSo::find(1))['ban_giay_hop_le']);
        $before=$this->snapshot();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertConflict();
        $this->assertSame($before,$this->snapshot());
    }
}
