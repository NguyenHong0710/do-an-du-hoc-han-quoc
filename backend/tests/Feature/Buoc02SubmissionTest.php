<?php

namespace Tests\Feature;

use App\Models\DangKyTruong;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\SchoolJourneyTestCase;

/** Current submission API; the old /lan-nop snapshot endpoint has been retired. */
class Buoc02SubmissionTest extends SchoolJourneyTestCase
{
    public function test_submission_gate_uses_real_approval_and_step03_and_preserves_history(): void
    {
        $row = DangKyTruong::findOrFail(1);
        $row->forceFill(['trang_thai_phe_duyet'=>'CHO_DUYET','nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null])->save();
        $payload=['ma_yeu_cau'=>(string)Str::uuid(),'items'=>[['id'=>1,'phien_ban'=>0,'ngay'=>'2026-02-01T09:00:00+07:00']]];
        $before=$row->fresh()->getAttributes();
        $this->journey('POST','/nop-theo-lo',$payload)->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->assertSame($before,$row->fresh()->getAttributes());
        $this->assertDatabaseCount('lich_su_dang_ky_truong',0);

        $this->completeDocuments(); // Real scans, paper receipts, translations and stamps; no gate mock.
        $this->journey('POST','/nop-theo-lo',$payload)->assertConflict()->assertJsonPath('message','Trường chưa được phê duyệt tại Bước 02.');
        $this->assertSame($before,$row->fresh()->getAttributes());
        $this->assertDatabaseCount('lich_su_dang_ky_truong',0);
        $row->forceFill(['trang_thai_phe_duyet'=>'DA_DUYET','nguoi_xet_duyet_id'=>$this->staff->id,'xet_duyet_luc'=>'2026-01-22'])->save();
        $this->journey('GET','/quy-trinh')->assertOk()->assertJsonPath('data.buoc_03_hoan_thanh',true)
            ->assertJsonPath('data.items.0.da_duyet',true);
        $this->assertDatabaseCount('lich_su_dang_ky_truong',0); // Reading eligibility never submits a school.
        $versions=DB::table('phien_ban_giay_to')->orderBy('id')->get()->toJson();
        $this->journey('POST','/nop-theo-lo',$payload,$this->student)->assertForbidden();
        $this->assertDatabaseCount('lich_su_dang_ky_truong',0);
        $this->journey('POST','/nop-theo-lo',$payload)->assertOk();
        $history=DB::table('lich_su_dang_ky_truong')->orderBy('id')->get()->toJson();
        $saved=$row->fresh()->getAttributes();
        $this->journey('POST','/nop-theo-lo',$payload)->assertOk(); // Same request must not append/overwrite history.
        $this->assertSame($history,DB::table('lich_su_dang_ky_truong')->orderBy('id')->get()->toJson());
        $this->assertSame($saved,$row->fresh()->getAttributes());
        $this->assertSame($versions,DB::table('phien_ban_giay_to')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('lich_su_dang_ky_truong',1);
        $this->assertDatabaseHas('lich_su_dang_ky_truong',['dang_ky_truong_id'=>1,'su_kien'=>'NOP_HO_SO','nguoi_thuc_hien_id'=>$this->staff->id,'phien_ban'=>1]);
        $this->assertSame('DA_NOP',$row->fresh()->trang_thai);
        $this->assertSame(1,$row->fresh()->phien_ban_quy_trinh);
        $this->assertNull(DangKyTruong::findOrFail(2)->ngay_nop);
        $payload['items'][0]['ngay']='2026-02-02T09:00:00+07:00';
        $this->journey('POST','/nop-theo-lo',$payload)->assertConflict();
        $this->assertSame($history,DB::table('lich_su_dang_ky_truong')->orderBy('id')->get()->toJson());
    }
}
