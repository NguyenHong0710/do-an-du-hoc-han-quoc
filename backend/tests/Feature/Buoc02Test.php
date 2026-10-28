<?php
namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Support\Buoc02;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\Buoc02TestCase;

class Buoc02Test extends Buoc02TestCase
{
    private function act(string $action,array $data=[], $user=null)
    {
        return $this->api('PATCH','/ho-so-du-hoc/'.$this->file->id.'/buoc-02',
            ['thao_tac'=>$action,'phien_ban'=>Buoc02::stage($this->file)->phien_ban,...$data],$user??$this->student);
    }

    private function approveBoth(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        $this->assertSame(['CHO_DUYET','CHO_DUYET'],DangKyTruong::orderBy('id')->pluck('trang_thai_phe_duyet')->all());
        foreach(DangKyTruong::orderBy('id')->get() as $r) $this->act('DUYET',['dang_ky_id'=>$r->id],$this->staff)->assertOk();
    }

    public function test_student_ranking_review_reorder_reapproval_and_history(): void
    {
        $this->approveBoth();
        $this->assertSame('COMPLETED',Buoc02::state($this->file));
        $approved=DangKyTruong::orderBy('id')->get()->map->only(['nguoi_xet_duyet_id','xet_duyet_luc','phan_hoi_phe_duyet'])->all();
        $this->act('LUU',['chuong_trinh_ids'=>[2,1]])->assertOk();
        $this->assertSame([2,1],DangKyTruong::orderBy('thu_tu_uu_tien')->pluck('chuong_trinh_truong_id')->all());
        $this->assertSame(['DA_DUYET','DA_DUYET'],DangKyTruong::orderBy('id')->pluck('trang_thai_phe_duyet')->all());
        $this->assertEquals($approved,DangKyTruong::orderBy('id')->get()->map->only(['nguoi_xet_duyet_id','xet_duyet_luc','phan_hoi_phe_duyet'])->all());
        $this->assertSame('COMPLETED',Buoc02::state($this->file));
        $event=Buoc02::stage($this->file)->lichSu()->latest('id')->first();
        $this->assertSame('B02_LUU',$event->su_kien);
        $this->assertSame('DA_DUYET',$event->chi_tiet_truoc['items'][0]['trang_thai_phe_duyet']);
        foreach ([$this->admin, $this->staff, $this->student] as $user) {
            $journal = $this->api('GET','/ho-so-du-hoc/'.$this->file->id.'/nhat-ky',[],$user)->assertOk()->json('data.items');
            $saved = collect($journal)->firstWhere('key','stage-'.$event->id);
            $this->assertNotNull($saved);
            $this->assertStringEndsWith(' · Lưu danh sách trường',$saved['noi_dung']);
        }
        $this->assertFalse(Schema::hasTable('lich_su_buoc02'));
    }

    public function test_permissions_stale_revisions_and_invalid_payloads(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,1]])->assertUnprocessable();
        $this->act('LUU',['chuong_trinh_ids'=>[1]])->assertOk();
        $this->act('LUU',['chuong_trinh_ids'=>[2],'phien_ban'=>0])->assertConflict();
        $this->act('GUI_DUYET')->assertOk();
        $id=DangKyTruong::first()->id;
        $this->act('DUYET',['dang_ky_id'=>$id])->assertForbidden();
        $this->act('DUYET',['dang_ky_id'=>$id],$this->account('STAFF'))->assertNotFound();
        $this->act('TU_CHOI',['dang_ky_id'=>$id],$this->admin)->assertConflict();
        $this->act('TU_CHOI',['dang_ky_id'=>$id,'phan_hoi'=>'Chọn lại kỳ nhập học'], $this->admin)->assertOk()->assertJsonPath('data.items.0.phan_hoi_phe_duyet','Chọn lại kỳ nhập học');
        $this->api('GET','/ho-so-du-hoc/'.$this->otherFile->id.'/buoc-02',[],$this->student)->assertNotFound();
        $this->act('GIOI_HAN',['gioi_han'=>2,'ly_do'=>'Ngoại lệ'])->assertUnprocessable();
        $this->act('GIOI_HAN',['gioi_han'=>3,'ly_do'=>'Ngoại lệ'],$this->admin)->assertUnprocessable();
    }

    public function test_reception_gate_no_step03_requirement_and_manual_completion_blocked(): void
    {
        $stage=$this->file->tienDoHoSo()->whereHas('giaiDoanHoSo',fn($q)=>$q->where('ma_giai_doan','TIEP_NHAN_HO_SO'))->first();
        $stage->update(['trang_thai'=>'NOT_STARTED','ngay_hoan_thanh'=>null]);
        $this->act('LUU',['chuong_trinh_ids'=>[1]])->assertConflict();
        $stage->update(['trang_thai'=>'COMPLETED','ngay_hoan_thanh'=>now()->subDay()]);
        $this->approveBoth();
        $this->assertFalse(\App\Support\QuyTrinhBuoc03::review($this->file)['hoan_thanh']);
        $this->api('PATCH','/ho-so-du-hoc/'.$this->file->id.'/tien-do/'.Buoc02::stage($this->file)->id,
            ['phien_ban'=>Buoc02::stage($this->file)->phien_ban,'trang_thai'=>'COMPLETED','ngay_bat_dau'=>now()->subDay()->format('Y-m-d\TH:i:sP'),'ngay_hoan_thanh'=>now()->format('Y-m-d\TH:i:sP'),'noi_dung_cong_khai'=>null,'ghi_chu'=>null,'ly_do_khong_ap_dung'=>null],$this->admin)->assertUnprocessable();
    }

    private function submit(DangKyTruong $r)
    {
        return $this->api('PATCH',$this->path().'/'.$r->id.'/ghi-nhan',[
            'phien_ban_cap_nhat'=>(int)$r->lichSu()->max('id'),'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->format('Y-m-d\TH:i:sP')],$this->staff);
    }

    public function test_old_submission_api_requires_step03_approval_without_capacity_limit(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        $this->submit($one)->assertUnprocessable(); // Real B03 completion gate.
        $this->mock(\App\Support\DieuKienNopSauBuoc03::class,fn($m)=>$m->shouldReceive('check')->andReturnNull());
        $this->submit($one)->assertConflict(); // Real B02 gate.
        $this->act('GUI_DUYET')->assertOk();
        foreach([$one,$two] as $r)$this->act('DUYET',['dang_ky_id'=>$r->id],$this->staff)->assertOk();
        $this->submit($one)->assertOk();
        $this->act('GIOI_HAN',['gioi_han'=>2],$this->staff)->assertUnprocessable();
        $this->submit($two)->assertOk();
        $this->act('GIOI_HAN',['gioi_han'=>1,'ly_do'=>'Giảm'],$this->admin)->assertUnprocessable();
        $this->act('DUNG_THEO_DUOI',['dang_ky_id'=>$one->id,'ly_do'=>'Học viên dừng lựa chọn này'],$this->staff)->assertOk();
        $this->assertSame('DA_NOP',$one->fresh()->trang_thai);
        $this->assertCount(1,Buoc02::occupied($this->file));
        $this->assertSame(1,(int)$this->file->fresh()->gioi_han_truong_dang_nop);
    }

    public function test_database_unique_and_atomic_history_failure(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        try { DB::table('dang_ky_truong')->where('chuong_trinh_truong_id',2)->update(['thu_tu_uu_tien'=>1]);$this->fail('Expected UNIQUE violation'); }
        catch(\Illuminate\Database\QueryException $e){$this->assertStringContainsString('UNIQUE',$e->getMessage());}
        DB::statement("CREATE TRIGGER b02_fail_history BEFORE INSERT ON lich_su_tien_do_ho_so BEGIN SELECT RAISE(ABORT, 'test atomicity'); END");
        $this->act('LUU',['chuong_trinh_ids'=>[2,1]])->assertStatus(500);
        $this->assertSame([1,2],DangKyTruong::orderBy('thu_tu_uu_tien')->pluck('chuong_trinh_truong_id')->all());
    }

    public function test_real_step03_completion_and_reopening_without_mocks(): void
    {
        $this->approveBoth();
        [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        $this->submit($one)->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();
        $this->stage('HOAN_THIEN_HO_SO')->assertOk();
        $this->assertTrue($this->review()['hoan_thanh']);
        $this->stage('NOP_HO_SO_TRUONG','PROCESSING')->assertUnprocessable();
        $this->submit($one)->assertOk();
        $this->stage('NOP_HO_SO_TRUONG','PROCESSING')->assertOk();
        $this->act('DUNG_THEO_DUOI',['dang_ky_id'=>$one->id,'ly_do'=>'Dừng để chọn trường khác'],$this->staff)->assertOk();
        // A stopped, locked rank must not prevent removing a later, unsubmitted choice.
        $this->act('LUU',['chuong_trinh_ids'=>[1],'ly_do'=>'Bỏ nguyện vọng thứ hai'])->assertOk();
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertOk();
        $this->act('GUI_DUYET')->assertOk();
        $this->act('DUYET',['dang_ky_id'=>$two->id],$this->admin)->assertOk();
        $this->receive(1)->assertOk();
        $this->submit($two)->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->receive()->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        $this->submit($two)->assertOk();
        $this->assertCount(1,Buoc02::occupied($this->file));
        $this->assertSame(1,$one->fresh()->thu_tu_uu_tien);
    }

    public function test_snapshot_submission_gate_uses_real_approval_and_step03(): void
    {
        $this->act('LUU',['chuong_trinh_ids'=>[1]])->assertOk();
        $row=DangKyTruong::first();$url=$this->path().'/'.$row->id.'/lan-nop';
        $review=$this->api('GET',$url.'/ra-soat',[],$this->staff)->assertOk()->json('data');
        $payload=['loai'=>'LAN_DAU','ma_ra_soat'=>$review['ma_ra_soat'],'ma_chong_trung'=>(string)\Illuminate\Support\Str::uuid(),'nop_luc'=>now()->toIso8601String(),'xac_nhan_nop_thuc_te'=>true];
        $this->api('POST',$url,$payload,$this->staff)->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        $this->api('POST',$url,$payload,$this->staff)->assertConflict()->assertJsonPath('message','Trường chưa được phê duyệt tại Bước 02.');
        $this->act('GUI_DUYET')->assertOk();$this->act('DUYET',['dang_ky_id'=>$row->id],$this->staff)->assertOk();
        $review=$this->api('GET',$url.'/ra-soat',[],$this->staff)->assertOk()->json('data');
        $this->assertTrue(collect($review['dieu_kien'])->firstWhere('ma','BUOC_02')['dat']);
        $this->assertDatabaseCount('lan_nop_ho_so_truong',0); // Checklist still required, never fabricate a submission.
        $checklistUrl=$this->path().'/'.$row->id.'/giay-to';
        $docId=$this->api('POST',$checklistUrl,['ma_yeu_cau'=>'TEST','ten_yeu_cau'=>'Giấy tờ thử','yeu_cau_ban_giay'=>false,'nguon_tai_lieu'=>'CHUNG','loai_giay_to_id'=>1],$this->staff)->assertCreated()->json('data.id');
        $schoolDoc=\App\Models\YeuCauGiayToTruong::findOrFail($docId);
        foreach(['CHON_PHIEN_BAN','DUYET'] as $action)$this->api('PATCH',$checklistUrl.'/'.$docId.'/thao-tac',['thao_tac'=>$action,'phien_ban_cap_nhat'=>(int)$schoolDoc->lichSu()->max('id'),'phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id],$this->staff)->assertOk();
        $review=$this->api('GET',$url.'/ra-soat',[],$this->staff)->assertOk()->json('data');
        $this->assertTrue($review['du_dieu_kien']);$payload['ma_ra_soat']=$review['ma_ra_soat'];
        $this->api('POST',$url,$payload,$this->staff)->assertCreated();
        $this->api('POST',$url,$payload,$this->staff)->assertOk(); // Idempotent retry, one immutable snapshot.
        $this->assertDatabaseCount('lan_nop_ho_so_truong',1);
        $this->assertDatabaseCount('chi_tiet_lan_nop_truong',1);
        $this->assertSame('DA_NOP',$row->fresh()->trang_thai);
    }

    public function test_expired_catalog_closed_dossier_privacy_and_legacy_api_are_guarded(): void
    {
        $this->api('GET','/ho-so-du-hoc/1/buoc-02')->assertUnauthorized();
        DB::table('chuong_trinh_truong')->where('id',2)->update(['han_nop_ho_so'=>now()->subDay()->toDateString()]);
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertConflict();
        $this->assertDatabaseCount('dang_ky_truong',0);
        $this->act('LUU',['chuong_trinh_ids'=>[1]])->assertOk();$this->act('GUI_DUYET')->assertOk();
        $row=DangKyTruong::first();
        $this->act('TU_CHOI',['dang_ky_id'=>$row->id,'phan_hoi'=>'Phản hồi công khai','ly_do'=>'Bí mật nội bộ'],$this->staff)->assertOk();
        $history=$this->api('GET','/ho-so-du-hoc/1/buoc-02/lich-su',[],$this->student)->assertOk()->getContent();
        $this->assertStringNotContainsString('nguoi_thuc_hien_id',$history);
        $this->assertStringNotContainsString('nguoi_xet_duyet_id',$history);
        $this->assertStringNotContainsString('Bí mật',$history);
        $this->create()->assertConflict();
        $this->api('PATCH',$this->path().'/'.$row->id.'/rut',['ly_do'=>'Rút'],$this->staff)->assertConflict();
        $this->file->update(['trang_thai'=>'DA_DONG']);
        $this->act('LUU',['chuong_trinh_ids'=>[]])->assertConflict();
        $this->act('GUI_DUYET',[],$this->admin)->assertConflict();
        $this->api('GET','/ho-so-du-hoc/1/buoc-02',[],$this->student)->assertOk()->assertJsonPath('data.can_sua',false);
    }

    public function test_legacy_records_are_not_inferred_as_approved_and_valid_results_free_school_slots(): void
    {
        $old=$this->file->dangKyTruong()->create(['chuong_trinh_truong_id'=>1,'trang_thai'=>'DA_NOP','ngay_nop'=>now()->subDay(),'nguoi_tao_id'=>$this->admin->id,'nguoi_cap_nhat_id'=>$this->admin->id,'ghi_chu'=>'Ghi chú cũ']);
        $before=$old->fresh()->getAttributes();
        $this->api('GET','/ho-so-du-hoc/1/buoc-02',[],$this->student)->assertOk()->assertJsonPath('data.items.0.trang_thai_phe_duyet',null)->assertJsonMissingPath('data.gioi_han');
        $this->assertSame($before,$old->fresh()->getAttributes());
        $this->act('LUU',['chuong_trinh_ids'=>[1,2]])->assertConflict();
        $this->act('LUU',['chuong_trinh_ids'=>[2]])->assertOk();
        $this->assertSame($before,$old->fresh()->getAttributes());
        $old->update(['trang_thai'=>'DAU','ngay_ket_qua'=>now(),'noi_dung_ket_qua'=>'Đậu']);
        $this->assertCount(0,Buoc02::occupied($this->file));
        $old->update(['ngay_ket_qua'=>now()->addDay()]);
        $this->assertCount(1,Buoc02::occupied($this->file));
    }

    public function test_capacity_counts_distinct_schools_and_submission_cannot_predate_approval(): void
    {
        // Two different programmes at one school consume a single school slot.
        DB::table('chuong_trinh_truong')->where('id',2)->update(['truong_id'=>1,'thang_nhap_hoc'=>9]);
        $this->approveBoth();
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        [$one,$two]=DangKyTruong::orderBy('id')->get()->all();
        // Move approval forward while keeping B03 completion earlier.
        $this->travel(2)->minutes();
        $one->forceFill(['xet_duyet_luc'=>now()])->save();
        $this->api('PATCH',$this->path().'/'.$one->id.'/ghi-nhan',['phien_ban_cap_nhat'=>(int)$one->lichSu()->max('id'),'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->subMinute()->toIso8601String()],$this->staff)->assertConflict()->assertJsonPath('message','Thời điểm nộp không được trước lần phê duyệt hiện hành.');
        $this->submit($one)->assertOk();$this->submit($two)->assertOk();
        $this->assertCount(1,Buoc02::occupied($this->file));
        $this->act('DUNG_THEO_DUOI',['dang_ky_id'=>$one->id,'ly_do'=>'Dừng một chương trình'],$this->staff)->assertOk();
        $this->assertCount(1,Buoc02::occupied($this->file));
        $this->act('DUNG_THEO_DUOI',['dang_ky_id'=>$two->id,'ly_do'=>'Dừng chương trình còn lại'],$this->staff)->assertOk();
        $this->assertCount(0,Buoc02::occupied($this->file));
    }
}
