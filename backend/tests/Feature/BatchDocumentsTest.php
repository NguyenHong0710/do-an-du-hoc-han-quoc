<?php
namespace Tests\Feature;

use App\Models\GiayToHoSo;
use App\Support\QuyTrinhBuoc03;
use App\Support\TiepNhanGiayTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BatchDocumentsTestCase;

class BatchDocumentsTest extends BatchDocumentsTestCase
{
    public function test_partial_upload_mixed_review_auto_paper_and_resubmission_preserve_history(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2,3]),$this->student)->assertCreated();
        $this->assertSame(3,DB::table('phien_ban_giay_to')->count());
        $this->assertSame(7,GiayToHoSo::where('trang_thai','NOT_SUBMITTED')->count());
        $this->assertSame(1,DB::table('thong_bao')->where('nguoi_nhan_id',$this->staff->id)->count());
        $review=$this->reviews([1,2,3]);$review['items'][2]['thao_tac']='TU_CHOI';$review['items'][2]['noi_dung']='Thiếu trang cuối.';
        $this->api('PATCH','/duyet-theo-lo',$review)->assertOk();
        $this->assertSame(2,DB::table('lich_su_giay_to')->where('su_kien','YEU_CAU_BAN_GIAY')->count());
        $this->assertSame(1,DB::table('thong_bao')->where('nguoi_nhan_id',$this->student->id)->count());
        foreach([1,2] as $id){$view=TiepNhanGiayTo::view(GiayToHoSo::find($id));$this->assertTrue($view['scan_da_duyet']);$this->assertTrue($view['da_yeu_cau_ban_giay']);$this->assertNull($view['so_ban_da_nhan']);$this->assertNotTrue($view['ban_giay_hop_le']);}
        $this->assertSame('NEEDS_SUPPLEMENT',GiayToHoSo::find(3)->trang_thai);
        $history=DB::table('lich_su_giay_to')->count();$versions=DB::table('phien_ban_giay_to')->get()->toJson();
        $this->api('PATCH','/duyet-theo-lo',$review)->assertConflict();
        $this->assertSame($history,DB::table('lich_su_giay_to')->count());
        $this->assertSame($versions,DB::table('phien_ban_giay_to')->get()->toJson());
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertConflict();
        $this->assertSame($history,DB::table('lich_su_giay_to')->count());
        $this->assertSame(1,DB::table('thong_bao')->where('nguoi_nhan_id',$this->student->id)->count());
        $message=DB::table('thong_bao')->where('nguoi_nhan_id',$this->student->id)->value('noi_dung');
        foreach(['CCCD','HOC_BA','GIAY_KHAI_SINH','Vui lòng nộp bản giấy','Thiếu trang cuối.'] as $text)$this->assertStringContainsString($text,$message);
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([3]),$this->student)->assertCreated();
        $this->assertSame(4,DB::table('phien_ban_giay_to')->count());
        $this->assertSame('COMPLETED',GiayToHoSo::find(1)->trang_thai);
        $this->assertSame('COMPLETED',GiayToHoSo::find(2)->trang_thai);
        $this->assertSame('SUBMITTED',GiayToHoSo::find(3)->trang_thai);
        $this->assertFalse(QuyTrinhBuoc03::review($this->file)['hoan_thanh']);
        foreach(Storage::disk('ho_so_private')->allFiles() as $path)$this->assertTrue(Storage::disk('ho_so_private')->exists($path));
    }
    public function test_batch_receipt_tracks_total_quantity_and_gates_translation(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2]))->assertOk();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1)],'trang_thai'=>'PROCESSING'])->assertStatus(422);
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1),$this->receipt(2,1,'BAN_SAO_CONG_CHUNG')]])->assertOk();
        $this->assertTrue(TiepNhanGiayTo::paper(GiayToHoSo::find(1))['du_ban']);
        $this->assertFalse(TiepNhanGiayTo::paper(GiayToHoSo::find(2))['du_ban']);
        $this->assertSame(1, GiayToHoSo::find(2)->so_ban_da_nhan);
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1),$this->revision(2)],'trang_thai'=>'PROCESSING'])->assertStatus(422);
        $this->assertNull(GiayToHoSo::find(1)->dich_thuat,'Failed second row rolls back first row.');
        $receipt=$this->receipt(2,2,'BAN_SAO_CONG_CHUNG');
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$receipt]])->assertOk();
        $count=DB::table('lich_su_giay_to')->count();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$receipt]])->assertConflict();
        $this->assertSame($count,DB::table('lich_su_giay_to')->count());
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2,'BAN_SAO_CONG_CHUNG')]])->assertStatus(422);
        $this->assertSame($count,DB::table('lich_su_giay_to')->count(),'Completed receipt cannot be repeated, even with a fresh revision.');
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1),$this->revision(2)],'trang_thai'=>'PROCESSING'])->assertOk();
        $this->assertSame('PROCESSING',GiayToHoSo::find(1)->dich_thuat);
        $this->assertFalse(QuyTrinhBuoc03::review($this->file)['hoan_thanh']);
    }
    public function test_valid_copy_count_preserves_history_and_rejects_invalid_legacy_confirmation(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([2]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([2]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[[...$this->receipt(2,1),'ban_giay_hop_le'=>false]]])->assertStatus(422);
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,0)]])->assertOk();
        $this->assertFalse(GiayToHoSo::find(2)->ban_giay_hop_le);
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,1)]])->assertOk();
        $this->assertTrue(GiayToHoSo::find(2)->ban_giay_hop_le);
        $this->assertFalse(TiepNhanGiayTo::paper(GiayToHoSo::find(2))['du_ban']);
        $history=DB::table('lich_su_giay_to')->orderBy('id')->get()->toArray();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,0)]])->assertStatus(422);
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(2)],'trang_thai'=>'COMPLETED'])->assertStatus(422);
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2)]],$this->admin)->assertOk();
        $this->assertTrue(TiepNhanGiayTo::paper(GiayToHoSo::find(2))['du_ban']);
        $this->assertNull(GiayToHoSo::find(2)->dich_thuat);
        $this->assertEquals($history,DB::table('lich_su_giay_to')->where('id','<=',end($history)->id)->orderBy('id')->get()->toArray());
    }
    public function test_permission_checks_apply_to_every_batch_api_and_document(): void
    {
        foreach([$this->otherStudent,$this->otherStaff] as $user)$this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$user)->assertNotFound();
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]),$this->student)->assertForbidden();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]),$this->otherStaff)->assertNotFound();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]),$this->admin)->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]],$this->student)->assertForbidden();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]],$this->otherStaff)->assertNotFound();
        $this->assertNull(GiayToHoSo::find(1)->so_ban_da_nhan);
        $mixed=$this->reviews([2]);$mixed['items'][]=[...$mixed['items'][0],'id'=>999];
        $this->api('PATCH','/duyet-theo-lo',$mixed)->assertNotFound();
        $this->assertSame('SUBMITTED',GiayToHoSo::find(2)->trang_thai);
        $this->file->update(['trang_thai'=>'DA_DONG']);
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([2]),$this->admin)->assertConflict();
    }
    public function test_failed_review_rolls_back_approval_auto_request_and_notification(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2]),$this->student)->assertCreated();
        $input=$this->reviews([1,2]);$input['items'][1]['thao_tac']='TU_CHOI';$input['items'][1]['noi_dung']='';
        $before=DB::table('lich_su_giay_to')->count();
        $this->api('PATCH','/duyet-theo-lo',$input)->assertStatus(422)->assertJsonValidationErrors('items.1');
        $this->assertSame('SUBMITTED',GiayToHoSo::find(1)->trang_thai);
        $this->assertSame($before,DB::table('lich_su_giay_to')->count());
        $this->assertSame(0,DB::table('thong_bao')->where('nguoi_nhan_id',$this->student->id)->count());
    }
    public function test_single_review_also_auto_requests_paper_and_preserves_previous_receipt(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$this->student)->assertCreated();
        $input=$this->reviews([1])['items'][0];unset($input['id'],$input['so_ban_can_nop'],$input['huong_dan_nop']);
        $this->api('PATCH','/1/thao-tac',$input)->assertOk();
        $this->assertTrue(TiepNhanGiayTo::paperRequested(GiayToHoSo::find(1)));
        $receipt=[...$this->receipt(1,1),'so_ban_can_nop'=>1];
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$receipt]])->assertOk();
        $requests=DB::table('lich_su_giay_to')->where('su_kien','YEU_CAU_BAN_GIAY')->count();
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertOk();
        $this->assertSame($requests,DB::table('lich_su_giay_to')->where('su_kien','YEU_CAU_BAN_GIAY')->count());
        $this->assertSame(1,GiayToHoSo::find(1)->so_ban_da_nhan);$this->assertTrue(GiayToHoSo::find(1)->ban_giay_hop_le);
    }
    public function test_multiple_files_and_failed_upload_leave_no_partial_versions_or_orphan_files(): void
    {
        $input=$this->uploads([1,2]);
        $input['items'][0]['files'][]=\Illuminate\Http\UploadedFile::fake()->createWithContent('trang-2.pdf',"%PDF-1.4\nPage two");
        $this->api('POST','/tai-scan-theo-lo',$input,$this->student)->assertCreated();
        $this->api('GET','/1',[],$this->student)->assertOk()->assertJsonCount(2,'data.phien_ban_hien_tai.files');
        $files=Storage::disk('ho_so_private')->allFiles();sort($files);
        $history=DB::table('lich_su_giay_to')->count();
        // Reject the second writer after both sets of bytes have been staged.
        $listener=function($version){if($version->giay_to_ho_so_id===4)throw \Illuminate\Validation\ValidationException::withMessages(['file'=>'Simulated second-document failure']);};
        \App\Models\PhienBanGiayTo::creating($listener);
        try{$this->api('POST','/tai-scan-theo-lo',$this->uploads([3,4]),$this->student)->assertStatus(422)->assertJsonValidationErrors('items.1');}
        finally{\App\Models\PhienBanGiayTo::flushEventListeners();}
        $after=Storage::disk('ho_so_private')->allFiles();sort($after);$this->assertSame($files,$after);
        $this->assertSame(2,DB::table('phien_ban_giay_to')->count());
        $this->assertSame($history,DB::table('lich_su_giay_to')->count());
        $this->assertSame('NOT_SUBMITTED',GiayToHoSo::find(3)->trang_thai);
    }
    public function test_total_receipt_requires_validity_before_translation(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertOk();
        $receipt=$this->receipt(1,1);$receipt['ban_giay_hop_le']=false;
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$receipt]])->assertUnprocessable();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1)],'trang_thai'=>'PROCESSING'])->assertUnprocessable();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]])->assertOk();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1)],'trang_thai'=>'PROCESSING'])->assertOk();
        $this->assertSame(1,GiayToHoSo::find(1)->so_ban_da_nhan);
    }
    public function test_scan_approval_does_not_bypass_translation_yellow_then_purple_or_final_guards(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2,4]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2,4]))->assertOk();
        $state=QuyTrinhBuoc03::review($this->file);
        $this->assertNotEmpty($state['buoc']['XIN_TEM_VANG']['thieu']);
        $this->assertFalse($state['hoan_thanh']);
        $this->assertSame([2,4],array_column(array_values(array_filter($state['items'],fn($doc)=>$doc['thuoc_bo_tem'])),'id'));
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1),$this->receipt(2,2),$this->receipt(4,1)]])->assertOk();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(1),$this->revision(2),$this->revision(4)],'trang_thai'=>'COMPLETED'])->assertOk();
        $state=QuyTrinhBuoc03::review($this->file);
        $this->assertSame([],$state['buoc']['XIN_TEM_VANG']['thieu']);
        $this->assertContains('Phải hoàn thành tem vàng hợp lệ trước.',$state['buoc']['XIN_TEM_TIM']['thieu']);
        try {QuyTrinhBuoc03::evidenceFor($this->file,'XIN_TEM_TIM','COMPLETED');$this->fail('Purple must wait for yellow');}
        catch(\Illuminate\Validation\ValidationException $e){$this->assertArrayHasKey('buoc_03',$e->errors());}
        // Simulate the pre-existing manual stage writer in RAM, using its required evidence.
        DB::table('giai_doan_ho_so')->insert(['id'=>1,'ma_giai_doan'=>'XIN_TEM_VANG']);
        DB::table('tien_do_ho_so')->insert(['ho_so_du_hoc_id'=>1,'giai_doan_ho_so_id'=>1,'trang_thai'=>'COMPLETED','phien_ban'=>1,
            'ngay_bat_dau'=>now(),'ngay_hoan_thanh'=>now(),'bang_chung_buoc03'=>QuyTrinhBuoc03::evidenceFor($this->file,'XIN_TEM_VANG','COMPLETED')]);
        $this->assertNotEmpty(QuyTrinhBuoc03::evidenceFor($this->file,'XIN_TEM_TIM','COMPLETED'));
        $state=QuyTrinhBuoc03::review($this->file);
        $this->assertFalse($state['hoan_thanh']);$this->assertNotEmpty($state['buoc']['HOAN_THIEN_HO_SO']['thieu']);
    }
    public function test_all_roles_read_same_document_state_and_checklist_never_deletes_old_data(): void
    {
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([1]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertOk();
        $reference=null;
        foreach([$this->admin,$this->staff,$this->student] as $user){
            $data=$this->api('GET','/1',[],$user)->assertOk()->json('data');
            $state=[$data['trang_thai'],$data['tiep_nhan']['scan_da_duyet'],$data['tiep_nhan']['da_yeu_cau_ban_giay']];
            $reference??=$state;$this->assertSame($reference,$state);
            $this->api('GET','/quy-trinh-buoc-03',[],$user)->assertOk()->assertJsonPath('data.hoan_thanh',false);
        }
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1)]])->assertOk();
        $copies=DB::table('ban_giay_ho_so')->get()->toJson();$files=Storage::disk('ho_so_private')->allFiles();
        $versions=DB::table('phien_ban_giay_to')->get()->toJson();$old=DB::table('lich_su_giay_to')->pluck('id')->all();
        $rows=array_map(fn($id)=>[...$this->revision($id),'yeu_cau_nop'=>$id!==1],range(1,10));
        $this->api('PATCH','/checklist',['items'=>$rows])->assertOk();
        $this->api('GET','/1',[],$this->student)->assertNotFound();
        $this->assertSame($versions,DB::table('phien_ban_giay_to')->get()->toJson());
        $this->assertSame(count($old),DB::table('lich_su_giay_to')->whereIn('id',$old)->count());
        $this->assertSame($copies,DB::table('ban_giay_ho_so')->get()->toJson());
        $this->assertSame($files,Storage::disk('ho_so_private')->allFiles());
        $this->assertSame(1,GiayToHoSo::find(1)->so_ban_da_nhan);
    }
}
