<?php
namespace Tests\Feature;

use App\Support\BoScan;
use App\Support\FileGiayTo;
use App\Support\RaSoatNopTruong;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Buoc03AcceptanceTest extends \Tests\Support\TiepNhanTestCase
{
    private function scan(array $files, $user=null, ?int $revision=null)
    {
        return $this->api('POST',$this->base().'/'.$this->doc->id.'/phien-ban',[
            'files'=>$files,'phien_ban_cap_nhat'=>$revision??(int)$this->doc->lichSu()->max('id')],$user??$this->student);
    }
    private function pages():array
    {
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jSxkAAAAASUVORK5CYII=');
        return [UploadedFile::fake()->createWithContent('trang-1.png',$png),UploadedFile::fake()->createWithContent('trang-2.pdf',"%PDF-1.4\nSecond page")];
    }
    private function decision(string $action)
    {
        return $this->api('PATCH',$this->base().'/'.$this->doc->id.'/thao-tac',['thao_tac'=>$action,
            'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id'),'phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id,'noi_dung'=>'Trang bị mờ'],$this->staff);
    }
    public function test_ordered_scan_set_is_one_version_approved_as_a_whole_and_old_set_survives():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();$this->scan($this->pages())->assertCreated()->assertJsonCount(2,'data.phien_ban_hien_tai.files');
        $version=$this->doc->fresh()->phienBanHienTai;$parts=BoScan::files($version,'giay-to/'.$this->doc->id,true);
        $this->assertSame(['trang-1.png','trang-2.pdf'],array_column($parts,'ten_file_goc'));$this->assertDatabaseCount('phien_ban_giay_to',1);
        $this->decision('DUYET')->assertOk();$this->assertTrue(RaSoatNopTruong::validFile($version,'giay-to/'.$this->doc->id));
        foreach([0,1] as $index)$this->api('GET',$this->base().'/'.$this->doc->id.'/phien-ban/'.$version->id.'/file?file_index='.$index,[],$this->student)->assertOk();
        $this->api('GET',$this->base().'/'.$this->doc->id.'/phien-ban/'.$version->id.'/file?file_index=2',[],$this->student)->assertNotFound();
        $this->scan($this->pages())->assertCreated();$this->decision('TU_CHOI')->assertOk();
        $this->assertSame('CHAP_NHAN',$version->fresh()->trang_thai_duyet);$this->assertDatabaseCount('phien_ban_giay_to',2);
        foreach($parts as $part)Storage::disk(FileGiayTo::DISK)->assertExists($part['duong_dan_file']);
        $this->api('GET',$this->base().'/'.$this->doc->id.'/phien-ban',[],$this->student)->assertJsonCount(2,'data.items')->assertJsonCount(2,'data.items.1.files');
    }
    public function test_scan_permissions_validation_stale_cleanup_and_tamper_checks():void
    {
        $this->choose()->assertOk();$this->requestDoc()->assertOk();
        $this->scan($this->pages(),$this->account('STAFF'))->assertNotFound();
        $this->scan([UploadedFile::fake()->createWithContent('bad.exe','not an image')])->assertUnprocessable();
        $this->api('POST',$this->base().'/'.$this->doc->id.'/phien-ban',['file'=>$this->pages()[0],'files'=>$this->pages(),'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id')],$this->student)->assertUnprocessable();
        $this->scan($this->pages(),null,0)->assertConflict();$this->assertSame([],Storage::disk(FileGiayTo::DISK)->allFiles());
        $this->scan($this->pages(),$this->admin)->assertCreated();$version=$this->doc->fresh()->phienBanHienTai;
        $part=BoScan::files($version,'giay-to/'.$this->doc->id)[1];Storage::disk(FileGiayTo::DISK)->put($part['duong_dan_file'],'damaged');
        $this->decision('DUYET')->assertConflict();$this->assertSame('CHO_DUYET',$version->fresh()->trang_thai_duyet);
        $this->assertFalse(RaSoatNopTruong::validFile($version,'giay-to/'.$this->doc->id));
    }
    private function bulk($user=null,array $overrides=[])
    {
        return $this->api('PATCH',$this->base().'/dich-thuat-cong-chung',['items'=>$this->file->giayToHoSo()->get()->map(fn($d)=>['id'=>$d->id,'phien_ban_cap_nhat'=>(int)$d->lichSu()->max('id')])->all(),'trang_thai'=>'PROCESSING',...$overrides],$user??$this->staff);
    }
    public function test_bulk_translation_is_atomic_scoped_and_updates_both_existing_fields():void
    {
        $this->prepareAcademic();$this->bulk($this->student)->assertForbidden();$this->bulk($this->account('STAFF'))->assertNotFound();
        $this->bulk()->assertOk();foreach($this->file->giayToHoSo()->get() as $doc){$this->assertSame('PROCESSING',$doc->dich_thuat);$this->assertSame('PROCESSING',$doc->cong_chung);}
        $this->bulk($this->admin,['trang_thai'=>'COMPLETED'])->assertOk();
        foreach($this->review()['items'] as $item)$this->assertSame('COMPLETED',$item['dich_thuat_cong_chung']);
        $docs=$this->file->giayToHoSo()->orderBy('id')->get();DB::table('giay_to_ho_so')->where('id',$docs[1]->id)->update(['so_ban_da_nhan'=>1]);
        $history=DB::table('lich_su_giay_to')->count();$this->bulk()->assertUnprocessable();
        $this->assertSame('COMPLETED',$docs[0]->fresh()->dich_thuat);$this->assertSame($history,DB::table('lich_su_giay_to')->count());
        $this->bulk(null,['items'=>[['id'=>$docs[0]->id,'phien_ban_cap_nhat'=>0]]])->assertConflict();
        config(['buoc03.quy_dinh.HOC_BA'=>['dich_thuat'=>false,'cong_chung'=>false]]);
        $this->bulk(null,['items'=>[['id'=>$docs[0]->id,'phien_ban_cap_nhat'=>(int)$docs[0]->lichSu()->max('id')]]])->assertUnprocessable();
    }
    public function test_journal_uses_real_events_and_hides_internal_or_technical_data_from_students():void
    {
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();
        $this->file->ghiChuHoSo()->create(['nguoi_tao_id'=>$this->admin->id,'noi_dung'=>'Private staff note','cho_hoc_sinh_xem'=>false]);
        $this->file->ghiChuHoSo()->create(['nguoi_tao_id'=>$this->admin->id,'noi_dung'=>'Public student note','cho_hoc_sinh_xem'=>true]);
        $this->file->ghiChuHoSo()->create(['nguoi_tao_id'=>$this->admin->id,'noi_dung'=>'[T3_REVIEW_V2] secret','cho_hoc_sinh_xem'=>false]);
        $path='/ho-so-du-hoc/'.$this->file->id.'/nhat-ky';$before=DB::table('lich_su_giay_to')->count();
        $admin=$this->api('GET',$path,[],$this->admin)->assertOk()->getContent();$student=$this->api('GET',$path,[],$this->student)->assertOk()->getContent();
        $this->assertStringContainsString('Private staff note',$admin);$this->assertStringNotContainsString('Private staff note',$student);
        $this->assertStringContainsString('Public student note',$student);$this->assertStringNotContainsString('T3_REVIEW',$admin);
        $this->api('GET',$path,[],$this->account('STAFF'))->assertNotFound();$this->api('GET',$path,[],$this->account('STUDENT'))->assertNotFound();
        $this->assertSame($before,DB::table('lich_su_giay_to')->count());
        $this->assertSame('Đã chuyển sang dịch thuật công chứng',\App\Support\NhatKyHoSo::document((object)['su_kien'=>'CONG_CHUNG','chi_tiet_sau'=>['yeu_cau'=>['dich_thuat'=>'COMPLETED','cong_chung'=>'PROCESSING']]]));
    }
}
