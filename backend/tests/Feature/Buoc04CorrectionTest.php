<?php
namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\LichSuDangKyTruong;
use App\Support\Buoc02;
use App\Support\DinhChinhDangKyTruong;
use Illuminate\Support\Facades\DB;
use Tests\Support\Buoc04CorrectionSqliteSchema;

class Buoc04CorrectionTest extends \Tests\Support\Buoc02TestCase
{
    private $school;
    private $otherSchool;
    private $eligible;

    protected function setUp(): void
    {
        parent::setUp();
        $url='/ho-so-du-hoc/'.$this->file->id.'/buoc-02';
        $this->api('PATCH',$url,['thao_tac'=>'LUU','phien_ban'=>Buoc02::stage($this->file)->phien_ban,'chuong_trinh_ids'=>[1,2]],$this->student)->assertOk();
        foreach(DangKyTruong::all() as $row)$this->api('PATCH',$url,['thao_tac'=>'DUYET','phien_ban'=>Buoc02::stage($this->file)->phien_ban,'dang_ky_id'=>$row->id],$this->staff)->assertOk();
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->completeStep03();
        $this->eligible=now()->startOfSecond();
        $this->travelTo(now()->addDays(5));
        [$this->school,$this->otherSchool]=DangKyTruong::orderBy('id')->get()->all();
        $before=DB::table('lich_su_dang_ky_truong')->get()->toJson();
        Buoc04CorrectionSqliteSchema::apply();
        $this->assertSame($before,DB::table('lich_su_dang_ky_truong')->get()->toJson());
        $this->assertTrue(DinhChinhDangKyTruong::ready());
    }

    private function date(int $hours): string {return $this->eligible->copy()->addHours($hours)->toIso8601String();}
    private function payload(string $state,array $dates=[]): array
    {
        return ['chi_trang_thai'=>true,'trang_thai_hien_tai'=>$this->school->fresh()->trang_thai,'trang_thai'=>$state,
            'phien_ban_cap_nhat'=>(int)$this->school->lichSu()->max('id'),...$dates];
    }
    private function change(string $state,array $dates=[],$user=null)
    {
        return $this->api('PATCH',$this->path().'/'.$this->school->id.'/ghi-nhan',$this->payload($state,$dates),$user??$this->staff);
    }
    private function submitted(): void {$this->change('DA_NOP',['ngay_nop'=>$this->date(1)])->assertOk();}
    private function accepted(): void {$this->submitted();$this->change('DAU',['ngay_ket_qua'=>$this->date(48)])->assertOk();}

    public function test_submit_correct_both_dates_and_results_preserves_all_old_history_and_other_schools(): void
    {
        $other=$this->otherSchool->fresh()->getAttributes();$otherHistory=$this->otherSchool->lichSu()->get()->toJson();
        $this->submitted();$old=$this->school->lichSu()->orderBy('id')->get()->toJson();
        $this->change('DA_NOP',['ngay_nop'=>$this->date(2)])->assertOk();
        $this->change('DAU',['ngay_ket_qua'=>$this->date(48)],$this->admin)->assertOk();
        $this->change('DAU',['ngay_ket_qua'=>$this->date(49)])->assertOk();
        $this->change('TRUOT',['ngay_ket_qua'=>$this->date(50)],$this->admin)->assertOk();
        $this->assertTrue($this->school->fresh()->ngay_nop->equalTo($this->date(2)));
        $this->change('DAU',['ngay_nop'=>$this->date(3),'ngay_ket_qua'=>$this->date(51)])->assertOk();
        $this->change('DAU',['ngay_nop'=>$this->date(4),'ngay_ket_qua'=>$this->date(51)])->assertOk();
        foreach([$this->student,$this->staff,$this->admin] as $user){
            $data=$this->api('GET',$this->path().'/'.$this->school->id,[],$user)->assertOk()->json('data');
            $this->assertSame('DAU',$data['trang_thai']);
            $this->assertTrue($this->eligible->copy()->addHours(4)->equalTo($data['ngay_nop']));
            $this->assertTrue($this->eligible->copy()->addHours(51)->equalTo($data['ngay_ket_qua']));
        }
        $this->assertSame($old,$this->school->lichSu()->orderBy('id')->limit(2)->get()->toJson());
        $this->assertSame($other,$this->otherSchool->fresh()->getAttributes());$this->assertSame($otherHistory,$this->otherSchool->lichSu()->get()->toJson());
        $event=$this->school->lichSu()->latest('id')->first();
        $this->assertSame($this->staff->id,$event->nguoi_thuc_hien_id);$this->assertNotNull($event->created_at);
        $this->assertStringContainsString('"truoc"',$event->ly_do);$this->assertStringContainsString('"sau"',$event->ly_do);
        $studentHistory=$this->api('GET',$this->path().'/'.$this->school->id.'/lich-su',[],$this->student)->assertOk()->json('data.items');
        $this->assertArrayNotHasKey('ly_do',$studentHistory[0]);
    }

    public function test_roles_scope_closed_dossier_and_official_choice_are_protected(): void
    {
        $this->accepted();$dates=['ngay_ket_qua'=>$this->date(49)];
        $this->change('TRUOT',$dates,$this->student)->assertForbidden();
        $this->change('TRUOT',$dates,$this->account('STAFF'))->assertNotFound();
        $this->file->update(['chuong_trinh_truong_id'=>$this->school->chuong_trinh_truong_id]);
        $this->change('TRUOT',$dates,$this->admin)->assertConflict();
        $this->change('DAU',$dates,$this->admin)->assertOk();
        $this->file->update(['trang_thai'=>'DA_DONG']);
        $this->change('DAU',['ngay_ket_qua'=>$this->date(50)],$this->admin)->assertConflict();
        $this->assertSame('DAU',$this->school->fresh()->trang_thai);
    }

    public function test_corrections_appear_in_existing_dossier_journal_for_all_roles(): void
    {
        $this->accepted();
        $this->change('DAU',['ngay_nop'=>$this->date(2),'ngay_ket_qua'=>$this->date(49)])->assertOk();
        $this->change('TRUOT',['ngay_ket_qua'=>$this->date(50)],$this->admin)->assertOk();
        $events=$this->school->lichSu()->whereIn('su_kien',['GHI_NHAN_NOP_THU_CONG','CAP_NHAT_KET_QUA'])->get();
        foreach([$this->admin,$this->staff,$this->student] as $user){
            $items=collect($this->api('GET','/ho-so-du-hoc/'.$this->file->id.'/nhat-ky',[],$user)->assertOk()->json('data.items'))->keyBy('key');
            foreach($events as $event){
                $item=$items->get('registration-'.$event->id);
                $this->assertNotNull($item,'Registration event missing from existing journal');
                $this->assertNotEmpty($item['nguoi_thuc_hien']);$this->assertNotEmpty($item['created_at']);
            }
            $this->assertStringContainsString('Đã đậu → Trượt',$items['registration-'.$events->last()->id]['noi_dung']);
            $this->assertStringNotContainsString('"truoc"',json_encode($items,JSON_UNESCAPED_UNICODE));
        }
        $this->api('GET','/ho-so-du-hoc/'.$this->file->id.'/nhat-ky',[],$this->account('STUDENT'))->assertNotFound();
        $this->api('GET','/ho-so-du-hoc/'.$this->file->id.'/nhat-ky',[],$this->account('STAFF'))->assertNotFound();
    }

    public function test_invalid_dates_and_transitions_never_change_saved_values(): void
    {
        $this->accepted();$before=$this->school->fresh()->getAttributes();$count=$this->school->lichSu()->count();
        foreach([
            ['ngay_ket_qua'=>null],['ngay_ket_qua'=>'2026-02-30T10:00:00+07:00'],['ngay_ket_qua'=>$this->date(0)],
            ['ngay_ket_qua'=>now()->addDay()->toIso8601String()],['ngay_ket_qua'=>$this->date(48),'ngay_nop'=>$this->date(49)],
            ['ngay_ket_qua'=>$this->date(48),'ngay_nop'=>$this->date(-1)],['ngay_ket_qua'=>$this->date(48),'ngay_nop'=>null],
        ] as $dates)$this->change('DAU',$dates)->assertUnprocessable();
        $this->change('TRUOT')->assertUnprocessable();
        $this->change('DA_NOP')->assertConflict();$this->change('CHUAN_BI')->assertUnprocessable();
        $this->assertSame($before,$this->school->fresh()->getAttributes());$this->assertSame($count,$this->school->lichSu()->count());
    }

    public function test_duplicate_stale_and_history_failure_are_atomic(): void
    {
        $this->accepted();$before=$this->school->fresh()->getAttributes();$count=$this->school->lichSu()->count();
        $this->change('DAU',['ngay_ket_qua'=>$this->date(48)])->assertConflict();
        $payload=$this->payload('TRUOT',['ngay_ket_qua'=>$this->date(49),'ngay_nop'=>$this->date(2)]);
        $calls=0;LichSuDangKyTruong::creating(function()use(&$calls){if(++$calls===2)throw new \RuntimeException('Second history insert fails');});
        try{$this->change('TRUOT',['ngay_ket_qua'=>$this->date(49),'ngay_nop'=>$this->date(2)])->assertStatus(500);}finally{LichSuDangKyTruong::flushEventListeners();}
        $this->assertSame($before,$this->school->fresh()->getAttributes());$this->assertSame($count,$this->school->lichSu()->count());
        $this->change('TRUOT',['ngay_ket_qua'=>$this->date(49),'ngay_nop'=>$this->date(2)])->assertOk();
        $this->api('PATCH',$this->path().'/'.$this->school->id.'/ghi-nhan',$payload,$this->staff)->assertConflict();
        $this->assertSame($count+2,$this->school->lichSu()->count());
    }

    public function test_document_change_does_not_erase_result_or_block_result_date_correction(): void
    {
        $this->accepted();
        $this->api('POST', $this->base().'/'.$this->doc->id.'/phien-ban', ['file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('changed.pdf', "%PDF-1.4\nChanged scan awaiting approval"), 'phien_ban_cap_nhat'=>(int)$this->doc->lichSu()->max('id')], $this->student)->assertCreated();
        $this->assertFalse($this->review()['hoan_thanh']);
        $this->change('TRUOT',['ngay_ket_qua'=>$this->date(49)])->assertOk();
        $this->change('TRUOT',['ngay_ket_qua'=>$this->date(50)])->assertOk();
        $this->assertTrue($this->school->fresh()->ngay_nop->equalTo($this->date(1)));
        $this->change('TRUOT',['ngay_ket_qua'=>$this->date(50),'ngay_nop'=>$this->date(2)])->assertUnprocessable();
    }

    public function test_correction_check_still_rejects_missing_evidence_and_invalid_statuses(): void
    {
        $this->accepted();
        foreach([
            ['trang_thai_sau'=>'DA_NOP'],['ngay_ket_qua'=>null],['ly_do'=>null],['ly_do'=>''],['noi_dung_ket_qua'=>null],['trang_thai_truoc'=>null],['ngay_nop_thuc_te'=>now()],
        ] as $bad){
            try{$this->school->lichSu()->create([...['su_kien'=>'CAP_NHAT_KET_QUA','trang_thai_truoc'=>'DAU','trang_thai_sau'=>'TRUOT',
                'nguoi_thuc_hien_id'=>$this->admin->id,'ngay_ket_qua'=>now(),'noi_dung_ket_qua'=>'Trượt','ly_do'=>'Đính chính'],...$bad]);$this->fail('Invalid history accepted');}
            catch(\Illuminate\Database\QueryException $e){$this->assertStringContainsString('CHECK constraint failed',$e->getMessage());}
        }
    }
}
