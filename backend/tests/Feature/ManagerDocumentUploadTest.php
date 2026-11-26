<?php
namespace Tests\Feature;
use App\Models\GiayToHoSo;
use App\Models\PhienBanGiayTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BatchDocumentsTestCase;

class ManagerDocumentUploadTest extends BatchDocumentsTestCase
{
    private function upload(int $id, $user, array $files = [], ?int $revision = null) {
        return $this->api('POST','/'.$id.'/phien-ban',['phien_ban_cap_nhat'=>$revision??$this->revision($id)['phien_ban_cap_nhat'],'files'=>$files?:[UploadedFile::fake()->createWithContent('scan.pdf',"%PDF-1.4\nStaff scan")]],$user);
    }
    public function test_admin_staff_versions_are_pending_readable_by_student_and_preserve_approved_evidence():void {
        $this->api('GET','/1')->assertOk()->assertJsonPath('data.can_tai_file',true);
        $this->upload(1,$this->admin,[UploadedFile::fake()->createWithContent('page-1.pdf',"%PDF-1.4\nOne"),UploadedFile::fake()->createWithContent('page-2.pdf',"%PDF-1.4\nTwo")])->assertCreated();
        $first=PhienBanGiayTo::first();$this->assertSame($this->admin->id,$first->nguoi_tai_len_id);
        $this->assertNotNull($first->created_at);$this->assertSame('CHO_DUYET',$first->trang_thai_duyet);
        $this->api('GET','/1',[],$this->student)->assertOk()->assertJsonCount(2,'data.phien_ban_hien_tai.files')->assertJsonPath('data.trang_thai','SUBMITTED');
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([1]))->assertOk();
        $old=$first->fresh()->getAttributes();$history=DB::table('lich_su_giay_to')->orderBy('id')->get()->keyBy('id')->toArray();
        $paths=Storage::disk('ho_so_private')->allFiles();$hashes=[];foreach($paths as $p)$hashes[$p]=hash('sha256',Storage::disk('ho_so_private')->get($p));
        $paper=GiayToHoSo::find(1)->only(['so_ban_can_nop','so_ban_da_nhan','ban_giay_hop_le','dich_thuat','cong_chung']);
        $this->upload(1,$this->staff)->assertCreated();
        $second=PhienBanGiayTo::orderByDesc('id')->first();$this->assertSame(2,$second->so_phien_ban);$this->assertSame($this->staff->id,$second->nguoi_tai_len_id);$this->assertSame('CHO_DUYET',$second->trang_thai_duyet);
        $this->assertSame($old,$first->fresh()->getAttributes());
        foreach($history as $id=>$row)$this->assertEquals($row,DB::table('lich_su_giay_to')->find($id));
        foreach($hashes as $p=>$hash)$this->assertSame($hash,hash('sha256',Storage::disk('ho_so_private')->get($p)));
        $this->assertSame($paper,GiayToHoSo::find(1)->only(array_keys($paper)));
        $this->api('GET','/1/phien-ban',[],$this->student)->assertOk()->assertJsonCount(2,'data.items');
        $this->api('GET','/1/phien-ban/'.$first->id.'/file?file_index=0',[],$this->student)->assertOk();
        $this->api('GET','/1/phien-ban/'.$second->id.'/file',[],$this->student)->assertOk();
        $this->assertSame($this->staff->id,DB::table('lich_su_giay_to')->where('su_kien','TAI_LEN')->orderByDesc('id')->value('nguoi_thuc_hien_id'));
    }
    public function test_assignment_document_scope_closed_dossier_and_completed_document_are_enforced():void {
        $this->upload(1,$this->otherStaff)->assertNotFound();
        $other=$this->file->replicate();$other->ma_ho_so='OTHER';$other->save();
        GiayToHoSo::forceCreate(['id'=>99,'ho_so_du_hoc_id'=>$other->id,'loai_giay_to_id'=>1,'yeu_cau_nop'=>true]);
        $this->api('POST','/99/phien-ban',['phien_ban_cap_nhat'=>0,'file'=>UploadedFile::fake()->createWithContent('scan.pdf',"%PDF-1.4\nwrong")],$this->admin)->assertNotFound();
        $this->upload(5,$this->admin)->assertCreated();$this->api('PATCH','/duyet-theo-lo',$this->reviews([5]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(5,1)]])->assertOk();
        $before=GiayToHoSo::find(5)->getAttributes();$versions=DB::table('phien_ban_giay_to')->count();$history=DB::table('lich_su_giay_to')->count();$files=Storage::disk('ho_so_private')->allFiles();
        foreach([$this->admin,$this->staff] as $user){$this->api('GET','/5',[],$user)->assertOk()->assertJsonPath('data.can_tai_file',false);$this->upload(5,$user)->assertConflict();}
        $this->assertSame($before,GiayToHoSo::find(5)->getAttributes());$this->assertSame($versions,DB::table('phien_ban_giay_to')->count());$this->assertSame($history,DB::table('lich_su_giay_to')->count());$this->assertSame($files,Storage::disk('ho_so_private')->allFiles());
        $this->file->update(['trang_thai'=>'DA_DONG']);$this->upload(1,$this->admin)->assertConflict();
    }
    public function test_invalid_and_duplicate_uploads_leave_no_extra_files_or_history():void {
        $this->upload(1,$this->staff,[UploadedFile::fake()->createWithContent('bad.pdf','not pdf')])->assertUnprocessable();
        $this->upload(1,$this->admin,[UploadedFile::fake()->createWithContent('bad.exe',"%PDF-1.4\n")])->assertUnprocessable();
        $this->upload(1,$this->admin,array_map(fn($i)=>UploadedFile::fake()->createWithContent('page'.$i.'.pdf',"%PDF-1.4\n"),range(1,21)))->assertUnprocessable();
        $this->assertSame([],Storage::disk('ho_so_private')->allFiles());$this->assertSame(0,DB::table('phien_ban_giay_to')->count());
        $revision=$this->revision(1)['phien_ban_cap_nhat'];$this->upload(1,$this->staff,[],$revision)->assertCreated();
        $files=Storage::disk('ho_so_private')->allFiles();$history=DB::table('lich_su_giay_to')->count();
        $this->upload(1,$this->staff,[],$revision)->assertConflict();
        $this->assertSame(1,DB::table('phien_ban_giay_to')->count());$this->assertSame($history,DB::table('lich_su_giay_to')->count());$this->assertSame($files,Storage::disk('ho_so_private')->allFiles());
    }
}
