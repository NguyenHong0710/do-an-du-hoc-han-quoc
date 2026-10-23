<?php
namespace Tests\Feature;
use App\Models\ThongBao;
use App\Support\ThongBaoGiayTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
class ChecklistThongBaoTest extends \Tests\Support\TiepNhanTestCase
{
    private function uploadNew(){return $this->api('POST',$this->base().'/'.$this->doc->id.'/phien-ban',['file'=>UploadedFile::fake()->createWithContent('test.pdf',"%PDF-1.4\nfixture"),'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id')],$this->student);}
    private function actNew(string $action,string $reason=''){return $this->api('PATCH',$this->base().'/'.$this->doc->id.'/thao-tac',['thao_tac'=>$action,'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id'),...(in_array($action,['DUYET','TU_CHOI'],true)?['phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id]:[]),'noi_dung'=>$reason],$this->staff);}
    public function test_list_is_one_summary_request_is_explicit_and_retries_never_duplicate():void
    {
        DB::table('loai_giay_to')->insert(['id'=>2,'ma_loai'=>'EXTRA','ten_loai'=>'Giấy khác']);$this->file->giayToHoSo()->create(['loai_giay_to_id'=>2]);
        $this->choose()->assertOk();$this->assertDatabaseCount('thong_bao',1);$this->assertStringContainsString('danh sách 2 loại',ThongBao::first()->noi_dung);
        $this->api('GET','/thong-bao',[],$this->student)->assertJsonPath('data.items.0.url','/hoc-sinh/ho-so/'.$this->file->id.'/giay-to#giay-to-ho-so');
        $this->assertFalse(\App\Support\TiepNhanGiayTo::requested($this->doc->fresh()));$this->uploadNew()->assertConflict();$this->choose()->assertOk();$this->assertDatabaseCount('thong_bao',1);
        $rev=(int)$this->doc->lichSu()->max('id');$this->requestDoc(null,null,$rev)->assertOk();$this->requestDoc(null,null,$rev)->assertOk();$this->assertDatabaseCount('thong_bao',2);
        $notice=ThongBao::latest('id')->first();$this->assertStringContainsString('file scan',$notice->noi_dung);$this->assertStringNotContainsString('bản giấy',$notice->noi_dung);$this->requestPaper()->assertUnprocessable();$this->receive()->assertUnprocessable();
        $this->uploadNew()->assertCreated();$this->assertSame($this->staff->id,ThongBao::latest('id')->value('nguoi_nhan_id'));
    }
    public function test_rejection_and_supplement_notify_with_reason_keep_versions_and_paper():void
    {
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->uploadNew()->assertCreated();$this->actNew('TU_CHOI','Thiếu trang')->assertOk();
        $this->assertStringContainsString('Thiếu trang',ThongBao::latest('id')->value('noi_dung'));$this->uploadNew()->assertCreated();$this->actNew('DUYET')->assertOk();$this->actNew('YEU_CAU_BO_SUNG','Trang cuối mờ')->assertOk();
        $this->assertStringContainsString('Trang cuối mờ',ThongBao::latest('id')->value('noi_dung'));$this->assertSame(3,$this->doc->fresh()->so_ban_da_nhan);$this->assertSame(3,$this->doc->phienBan()->count());
        $count=ThongBao::count();$event=$this->doc->lichSu()->latest('id')->first();ThongBaoGiayTo::publish($this->file->fresh(),$this->doc->fresh(),$event,$this->staff);$this->assertSame($count,ThongBao::count());
    }
    public function test_paper_request_is_separate_idempotent_and_preserves_receipts():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->approvedFile();
        $before=ThongBao::count();$rev=(int)$this->doc->lichSu()->max('id');
        $this->requestPaper()->assertOk();$this->requestPaper(['phien_ban_cap_nhat'=>$rev])->assertOk();
        $this->assertSame($before+1,ThongBao::count());$notice=ThongBao::latest('id')->first();
        $this->assertStringContainsString('3 bản',$notice->noi_dung);$this->assertStringContainsString('Nộp bản sao công chứng',$notice->noi_dung);
        $this->assertStringNotContainsString('scan',$notice->noi_dung);
        $this->choose()->assertOk();$this->assertSame($before+1,ThongBao::count());
        $this->receive(1)->assertOk();$this->requestPaper(['so_ban_can_nop'=>4])->assertOk();$this->assertSame(1,$this->doc->fresh()->so_ban_da_nhan);
        $this->receive(4)->assertOk();$count=ThongBao::count();$this->requestPaper(['so_ban_can_nop'=>5])->assertOk();
        $this->assertSame($count,ThongBao::count());$this->assertSame(4,$this->doc->fresh()->so_ban_can_nop);
        $this->choose(false)->assertOk();$this->choose()->assertOk();$this->assertSame(4,$this->doc->fresh()->so_ban_da_nhan);
        $this->assertSame('COMPLETED',$this->doc->fresh()->trang_thai);
        $count=ThongBao::count();$this->requestDoc()->assertOk();$this->assertSame($count,ThongBao::count());
    }
    public function test_paper_request_permissions_stale_and_atomic_notification():void
    {
        $this->choose()->assertOk();$this->readyPaper();$this->requestPaper([], $this->student)->assertForbidden();
        $this->requestPaper([], $this->account('STAFF'))->assertNotFound();
        $this->requestPaper(['phien_ban_cap_nhat'=>0,'so_ban_can_nop'=>4])->assertConflict();
        $history=$this->doc->lichSu()->count();$notices=ThongBao::count();
        DB::unprepared("CREATE TRIGGER reject_notice BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->requestPaper(['so_ban_can_nop'=>4])->assertStatus(503);$this->assertSame(3,$this->doc->fresh()->so_ban_can_nop);
        $this->assertSame($history,$this->doc->lichSu()->count());$this->assertSame($notices,ThongBao::count());
    }
    public function test_history_hides_selection_without_deleting_events():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->approvedFile();$this->requestPaper()->assertOk();$this->receive()->assertOk();
        $count=$this->doc->lichSu()->count();
        $events=$this->api('GET',$this->base().'/'.$this->doc->id.'/lich-su',[],$this->student)->assertOk()->json('data.items');
        $this->assertSame(['NHAN_BAN','YEU_CAU_BAN_GIAY','DUYET','YEU_CAU_FILE'],array_column($events,'su_kien'));
        $this->assertSame($count,$this->doc->lichSu()->count());$this->assertGreaterThan(count($events),$count);
    }
    public function test_permissions_stale_edits_and_closed_files_are_protected():void
    {
        $this->choose(true,$this->student)->assertForbidden();$this->choose(true,$this->account('STAFF'))->assertNotFound();$this->choose(true,$this->admin)->assertOk();
        $this->choose(false,null,['phien_ban_cap_nhat'=>0])->assertConflict();$this->requestDoc(null,$this->student)->assertForbidden();$this->requestDoc(null,$this->account('STAFF'))->assertNotFound();$this->assertDatabaseCount('thong_bao',1);
        $this->file->update(['trang_thai'=>'DA_DONG']);$this->requestDoc(null,$this->admin)->assertConflict();
    }
    public function test_notification_failure_rolls_back_the_entire_list_or_request():void
    {
        DB::unprepared("CREATE TRIGGER reject_notice BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->choose()->assertStatus(503);$this->assertNull($this->doc->fresh()->yeu_cau_nop);$this->assertDatabaseCount('lich_su_giay_to',0);
    }
    public function test_batch_stale_revision_does_not_partially_save():void
    {
        $this->choose()->assertOk();DB::table('loai_giay_to')->insert(['id'=>2,'ma_loai'=>'OTHER','ten_loai'=>'Khác']);$extra=$this->file->giayToHoSo()->create(['loai_giay_to_id'=>2]);
        $this->api('PATCH',$this->base().'/checklist',['items'=>[['id'=>$this->doc->id,'yeu_cau_nop'=>false,'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id')],['id'=>$extra->id,'yeu_cau_nop'=>true,'phien_ban_cap_nhat'=>999]]],$this->staff)->assertConflict();
        $this->assertTrue($this->doc->fresh()->yeu_cau_nop);$this->assertNull($extra->fresh()->yeu_cau_nop);$this->assertDatabaseCount('thong_bao',1);
    }
    public function test_notification_visibility_reassignment_and_no_fallback():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->uploadNew()->assertCreated();$id=ThongBao::latest('id')->value('id');
        $this->api('PATCH','/thong-bao/'.$id.'/da-doc',[],$this->student)->assertNotFound();$this->api('PATCH','/thong-bao/'.$id.'/da-doc',[],$this->staff)->assertOk();
        $this->file->update(['nhan_vien_id'=>null]);$this->api('GET','/thong-bao',[],$this->staff)->assertJsonCount(0,'data.items');$this->api('PATCH','/thong-bao/'.$id.'/da-doc',[],$this->staff)->assertNotFound();
        $count=ThongBao::count();$this->uploadNew()->assertCreated();$this->assertSame($count,ThongBao::count());$this->api('GET','/thong-bao',[],$this->admin)->assertJsonCount(0,'data.items');
    }
    public function test_inactive_recipient_receives_nothing_and_legacy_mutations_are_rejected():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->staff->forceFill(['trang_thai'=>'BI_KHOA'])->save();$this->uploadNew()->assertCreated();$this->assertDatabaseCount('thong_bao',2);
        $this->api('PATCH',$this->base().'/'.$this->doc->id.'/thao-tac',['thao_tac'=>'MIEN','noi_dung'=>'old','phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id')],$this->admin)->assertConflict();
    }
}
