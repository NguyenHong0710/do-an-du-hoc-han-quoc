<?php
namespace Tests\Feature;
use App\Models\GiayToHoSo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BatchDocumentsTestCase;
class PaperTypeCleanupTest extends BatchDocumentsTestCase
{
    protected function setUp(): void { parent::setUp(); Schema::drop('ban_giay_ho_so'); }
    public function test_total_receipt_without_type_table_preserves_counts_and_rolls_back_batch(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,1)]])->assertOk();
        $this->assertSame(1,GiayToHoSo::find(2)->so_ban_da_nhan);
        $before=DB::table('lich_su_giay_to')->count();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1),$this->receipt(2,0)]])->assertUnprocessable();
        $this->assertNull(GiayToHoSo::find(1)->so_ban_da_nhan);
        $this->assertSame(1,GiayToHoSo::find(2)->so_ban_da_nhan);
        $this->assertSame($before,DB::table('lich_su_giay_to')->count());
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2)]])->assertOk();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(2)],'trang_thai'=>'COMPLETED'])->assertOk();
        $this->assertSame(2,GiayToHoSo::find(2)->so_ban_da_nhan);
        $this->assertFalse(Schema::hasTable('ban_giay_ho_so'));
    }
    public function test_type_payload_is_rejected_without_writing(): void
    {
        $item=[...$this->revision(1),'ban_giay_hop_le'=>true,'ban_giay'=>[['loai_ban'=>'BAN_GOC','so_da_nhan'=>2]]];
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$item]])->assertUnprocessable();
        $this->assertNull(GiayToHoSo::find(1)->so_ban_da_nhan);
    }
}
