<?php
namespace Tests\Support;
use App\Support\QuyTrinhBuoc03;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

abstract class TiepNhanTestCase extends Buoc03TestCase
{
    protected function setUp():void
    {
        parent::setUp();$this->assertSame(':memory:',DB::connection()->getDatabaseName());
        Schema::table('giay_to_ho_so',fn(Blueprint $t)=>$t->boolean('yeu_cau_nop')->nullable());
        Schema::create('thong_bao',function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_nhan_id');$t->string('tieu_de');$t->text('noi_dung');$t->boolean('da_doc')->default(false);$t->unsignedBigInteger('ho_so_du_hoc_id')->nullable();$t->unsignedBigInteger('lich_su_giay_to_id')->nullable();$t->timestamps();$t->foreign('lich_su_giay_to_id')->references('id')->on('lich_su_giay_to')->restrictOnDelete();$t->unique(['nguoi_nhan_id','lich_su_giay_to_id']);});
        (require database_path('migrations/2026_10_22_000001_simplify_document_intake.php'))->up();
        config(['buoc03.quy_dinh'=>['TUY_CHON'=>['dich_thuat'=>false,'cong_chung'=>false],'HOC_BA'=>['dich_thuat'=>true,'cong_chung'=>true],'BANG_TOT_NGHIEP'=>['dich_thuat'=>true,'cong_chung'=>true],'CCCD'=>['dich_thuat'=>false,'cong_chung'=>false]]]);
        $this->doc->refresh();
    }
    protected function choose(bool $selected=true,$user=null,array $overrides=[])
    {
        $rows=$this->file->giayToHoSo()->orderBy('id')->get()->map(fn($d)=>['id'=>$d->id,'phien_ban_cap_nhat'=>(int)$d->lichSu()->max('id'),'yeu_cau_nop'=>$selected])->all();
        $rows[0]=[...$rows[0],...$overrides];return $this->api('PATCH',$this->base().'/checklist',['items'=>$rows],$user??$this->staff);
    }
    protected function requestDoc($doc=null,$user=null,?int $revision=null)
    {
        $doc??=$this->doc;return $this->api('POST',$this->base().'/'.$doc->id.'/yeu-cau-nop',['phien_ban_cap_nhat'=>$revision??(int)$doc->lichSu()->max('id')],$user??$this->staff);
    }
    protected function requestPaper(array $extra=[], $user=null)
    {
        return $this->api('POST',$this->base().'/'.$this->doc->id.'/yeu-cau-ban-giay',[
            'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id'),'so_ban_can_nop'=>3,'huong_dan_nop'=>'Nộp bản sao công chứng',...$extra],$user??$this->staff);
    }
    protected function readyPaper():void
    {
        $this->requestDoc()->assertOk();$this->approvedFile();$this->requestPaper()->assertOk();
    }
    protected function receive(int $count=3,bool $valid=true,$user=null)
    {
        return $this->edit(['thao_tac'=>'NHAN_BAN','so_ban_da_nhan'=>$count,'ban_giay_hop_le'=>$valid],$user);
    }
    protected function stamp(string $group='THPT',$user=null)
    {
        return $this->api('PATCH',$this->base().'/bo-tem',['loai_bo'=>$group,'items'=>$this->file->giayToHoSo()->orderBy('id')->get()->map(fn($d)=>['id'=>$d->id,'phien_ban_cap_nhat'=>(int)$d->lichSu()->max('id')])->all()],$user??$this->staff);
    }
    protected function prepareAcademic():void
    {
        DB::table('loai_giay_to')->where('id',1)->update(['ma_loai'=>'HOC_BA']);
        DB::table('loai_giay_to')->insert(['id'=>2,'ma_loai'=>'BANG_TOT_NGHIEP','ten_loai'=>'Bằng tốt nghiệp']);
        $second=$this->file->giayToHoSo()->create(['loai_giay_to_id'=>2]);$this->choose()->assertOk();
        $first=$this->doc;
        foreach([$first,$second] as $d){$this->doc=$d;$this->requestDoc()->assertOk();$this->approvedFile();$this->requestPaper()->assertOk();$paper=\App\Support\TiepNhanGiayTo::paper($this->doc->fresh());if(!$paper['du_ban']||!$paper['ban_giay_hop_le'])$this->receive()->assertOk();foreach(['DICH_THUAT','CONG_CHUNG'] as $action)$this->edit(['thao_tac'=>$action,'trang_thai'=>'COMPLETED'])->assertOk();}
        $this->doc=$first;$this->stamp()->assertOk();
    }
}
