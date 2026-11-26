<?php
namespace Tests\Feature;

use App\Models\BanGiayHoSo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\Support\BatchDocumentsTestCase;

class PaperTypeCleanupTest extends BatchDocumentsTestCase
{
    public function test_retired_names_cannot_be_created_or_renamed_through_the_model(): void
    {
        $valid=BanGiayHoSo::create(['giay_to_ho_so_id'=>1,'loai_ban'=>'Bản công chứng','so_can_nop'=>4,'so_da_nhan'=>4,'ap_dung'=>true]);
        $before=DB::table('ban_giay_ho_so')->get()->toJson();
        foreach(['bản dịch thuật','BẢN DỊCH THUẬT','BAN_DICH_THUAT','ban-dich-thuat','  bản   dịch thuật  ','DICH_THUAT',"ba\u{0309}n di\u{0323}ch thua\u{0323}\u{0302}t"] as $type) {
            foreach([false,true] as $rename) {
                try {
                    $copy=$rename?$valid->fresh():new BanGiayHoSo(['giay_to_ho_so_id'=>1]);
                    $copy->loai_ban=$type; $copy->save();
                    $this->fail('Retired type was saved: '.$type);
                } catch(ValidationException $e) { $this->assertArrayHasKey('loai_ban',$e->errors()); }
            }
        }
        $this->assertSame($before,DB::table('ban_giay_ho_so')->get()->toJson());
    }

    public function test_batch_rejects_retired_type_and_rolls_back_other_receipts(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2]))->assertOk();
        $before=[];
        foreach(['giay_to_ho_so','ban_giay_ho_so','lich_su_giay_to','thong_bao'] as $table) $before[$table]=DB::table($table)->get()->toJson();
        foreach(['bản dịch thuật','BAN_DICH_THUAT','BẢN DỊCH THUẬT','dich-thuat'] as $type) {
            $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1),$this->receipt(2,2,$type)]])->assertUnprocessable()->assertJsonValidationErrors('items.1');
            foreach($before as $table=>$rows) $this->assertSame($rows,DB::table($table)->get()->toJson());
        }
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1),$this->receipt(2,2,'BAN_SAO_CONG_CHUNG')]])->assertOk();
        $this->assertSame(2,DB::table('ban_giay_ho_so')->count());
    }
}

