<?php
namespace Tests\Feature;
use App\Models\DangKyTruong;
use App\Support\QuyTrinhTruong;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\SchoolJourneyTestCase;

class SchoolJourneyTest extends SchoolJourneyTestCase
{
    public function test_step03_gate_blocks_submission_without_changing_any_school():void {
        $this->event(1,'NOP_HO_SO',['ngay'=>'2026-02-01T09:00:00+07:00'])->assertUnprocessable();
        $this->assertNull(DangKyTruong::find(1)->ngay_nop);
        $this->assertDatabaseCount('lich_su_dang_ky_truong',0);
    }
    public function test_batch_is_atomic_checks_approval_and_idempotent():void {
        // Step03 itself is tested above and in its existing suites; isolate school-side transitions here.
        $this->mock(\App\Support\DieuKienNopSauBuoc03::class)->shouldReceive('check');
        $data=['ma_yeu_cau'=>(string)\Illuminate\Support\Str::uuid(),'items'=>[
            ['id'=>1,'phien_ban'=>0,'ngay'=>'2026-02-01T09:00:00+07:00'],
            ['id'=>2,'phien_ban'=>0,'ngay'=>'2026-02-02T09:00:00+07:00']]];
        DangKyTruong::find(2)->forceFill(['trang_thai_phe_duyet'=>'CHO_DUYET'])->save();
        $this->journey('POST','/nop-theo-lo',$data)->assertStatus(409);
        $this->assertNull(DangKyTruong::find(1)->ngay_nop);
        DangKyTruong::find(2)->forceFill(['trang_thai_phe_duyet'=>'DA_DUYET'])->save();
        $this->journey('POST','/nop-theo-lo',$data)->assertOk();
        $this->journey('POST','/nop-theo-lo',$data)->assertOk();
        $this->assertDatabaseCount('lich_su_dang_ky_truong',2);
        $this->assertNull(DangKyTruong::find(3)->ngay_nop);
        $data['items'][0]['ngay']='2026-02-03T09:00:00+07:00';
        $this->journey('POST','/nop-theo-lo',$data)->assertStatus(409);
    }
    public function test_interview_is_distinct_from_admission_and_rejected_school_cannot_continue():void {
        $this->submitted(1);
        $this->event(1,'INVOICE',['ngay'=>'2026-02-02T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'DAU','ngay'=>'2026-02-02T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_PHONG_VAN','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'DAU','ngay'=>'2026-02-03T09:00:00+07:00'])->assertOk();
        $this->assertSame('DA_NOP',DangKyTruong::find(1)->trang_thai);
        $this->event(1,'TUYEN_SINH',['trang_thai'=>'DAU','ngay'=>'2026-02-04T09:00:00+07:00'])->assertOk();
        $this->assertSame('DAU',DangKyTruong::find(1)->trang_thai);
        $this->submitted(2);
        $this->event(2,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->event(2,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'TRUOT','ngay'=>'2026-02-03T09:00:00+07:00','ly_do'=>'Không đạt'])->assertOk();
        $this->event(2,'INVOICE',['ngay'=>'2026-02-04T09:00:00+07:00'])->assertUnprocessable();
        $this->choose(2)->assertUnprocessable();
    }
    public function test_interview_status_updates_preserve_date_and_keep_result_date_separate():void {
        $this->submitted(1);
        $base=['yeu_cau'=>'CO','trang_thai'=>'CHO_PHONG_VAN'];
        $this->event(1,'PHONG_VAN',[...$base,'ngay'=>'2026-02-03T09:00:00+07:00'])->assertOk();
        $this->event(1,'PHONG_VAN',[...$base,'ngay'=>null,'ly_do'=>'Chờ xác nhận'])->assertOk();
        $this->assertSame('2026-02-03T02:00:00.000000Z',DangKyTruong::find(1)->quy_trinh['phong_van']['ngay']);
        // Rescheduling earlier is allowed, provided it is after submission.
        $this->event(1,'PHONG_VAN',[...$base,'ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA'])->assertOk();
        $interview=DangKyTruong::find(1)->quy_trinh['phong_van']['ngay'];
        $before=DangKyTruong::find(1)->getAttributes();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA','ngay'=>'2026-02-03T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'DAU','ngay'=>'2026-02-01T09:00:00+07:00'])->assertUnprocessable();
        $this->assertSame($before,DangKyTruong::find(1)->getAttributes());
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'DAU','ngay'=>'2026-02-04T09:00:00+07:00'])->assertOk();
        $this->journey('GET','/quy-trinh')->assertOk()
            ->assertJsonPath('data.items.0.quy_trinh.phong_van.ngay',$interview)
            ->assertJsonPath('data.items.0.quy_trinh.phong_van.ngay_ket_qua','2026-02-04T02:00:00.000000Z');
        $this->event(1,'INVOICE',['ngay'=>'2026-02-03T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'INVOICE',['ngay'=>'2026-02-05T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'TUYEN_SINH',['trang_thai'=>'DAU','ngay'=>'2026-02-04T10:00:00+07:00'])->assertOk();
        $this->event(1,'INVOICE',['ngay'=>'2026-02-05T09:00:00+07:00'])->assertOk();
        $this->assertSame('DAU',DangKyTruong::find(1)->trang_thai);
    }
    public function test_interview_cannot_complete_without_actual_past_date():void {
        $this->submitted(1);
        $base=['yeu_cau'=>'CO','trang_thai'=>'CHO_PHONG_VAN'];
        $this->event(1,'PHONG_VAN',$base)->assertOk();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA'])->assertUnprocessable();
        $future=now()->addYear()->format('Y-m-d\TH:i:sP');
        $this->event(1,'PHONG_VAN',[...$base,'ngay'=>$future])->assertOk();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA'])->assertUnprocessable();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'CHO_KET_QUA','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>'TRUOT','ngay'=>'2026-02-03T09:00:00+07:00','ly_do'=>'Không đạt'])->assertOk();
        $this->assertSame('2026-02-02T02:00:00.000000Z',DangKyTruong::find(1)->quy_trinh['phong_van']['ngay']);
    }
    public function test_priority_suggestion_does_not_choose_or_replace_official_school():void {
        $this->submitted(1); $this->invoice(2);
        $this->journey('GET','/quy-trinh')->assertOk()->assertJsonPath('data.de_xuat_id',2)->assertJsonPath('data.con_nguyen_vong_cao_hon_dang_cho',true)->assertJsonPath('data.chinh_thuc_id',null);
        $this->choose(2,$this->staff)->assertOk();
        $this->invoice(1);
        $this->journey('GET','/quy-trinh')->assertOk()->assertJsonPath('data.de_xuat_id',1)->assertJsonPath('data.dang_chon_id',2)->assertJsonPath('data.chinh_thuc_id',null);
        $this->assertNull(DangKyTruong::find(3)->ngay_nop);
        $this->choose(3)->assertUnprocessable();
    }
    public function test_proof_versions_sync_scope_and_explicit_confirmation_lock():void {
        $this->invoice(1);
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()])->assertUnprocessable();
        $this->choose(1)->assertOk();
        foreach ([$this->student,$this->admin,$this->staff] as $i=>$u) {
            $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf('v'.$i)],$u)->assertCreated();
        }
        $s=DangKyTruong::find(1)->quy_trinh['hoc_phi']; $this->assertCount(3,$s['files']);
        $this->assertFalse(QuyTrinhTruong::choiceLocked($this->file->fresh()));
        foreach ([$this->student,$this->staff,$this->admin] as $u) {
            $this->journey('GET','/quy-trinh',[],$u)->assertOk()->assertJsonPath('data.items.0.quy_trinh.hoc_phi.trang_thai','CHO_XAC_NHAN');
            $this->journey('GET','/1/quy-trinh/tep/'.$s['files'][0]['id'],[],$u)->assertOk()->assertStreamedContent("%PDF-1.4\nv0");
        }
        foreach ([$this->otherStaff,$this->otherStudent] as $u) {
            $this->journey('GET','/1/quy-trinh/tep/'.$s['files'][0]['id'],[],$u)->assertNotFound();
            $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()],$u)->assertNotFound();
        }
        $this->event(1,'XAC_NHAN_HOC_PHI',['ngay'=>'2026-02-05T09:00:00+07:00','chung_tu_id'=>$s['chung_tu_id']],$this->student)->assertForbidden();
        $this->event(1,'XAC_NHAN_HOC_PHI',['ngay'=>'2026-02-05T09:00:00+07:00','chung_tu_id'=>$s['files'][0]['id']])->assertUnprocessable();
        $this->event(1,'XAC_NHAN_HOC_PHI',['ngay'=>'2026-02-05T09:00:00+07:00','chung_tu_id'=>$s['chung_tu_id']])->assertOk();
        $this->assertTrue(QuyTrinhTruong::choiceLocked($this->file->fresh()));
        // Students retain read access after confirmation, but cannot upload another proof.
        $this->journey('GET','/quy-trinh',[],$this->student)->assertOk()->assertJsonPath('data.items.0.quy_trinh.hoc_phi.trang_thai','DA_NOP');
        $this->journey('GET','/1/quy-trinh/tep/'.$s['files'][0]['id'],[],$this->student)->assertOk()->assertStreamedContent("%PDF-1.4\nv0");
        $this->journey('GET','/1/quy-trinh/tep/'.$s['files'][0]['id'].'?xem=1',[],$this->student)->assertOk()->assertStreamedContent("%PDF-1.4\nv0");
        $historyCount=DB::table('lich_su_dang_ky_truong')->count();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-06T09:00:00+07:00','file'=>$this->pdf()],$this->student)->assertUnprocessable();
        $this->assertDatabaseCount('lich_su_dang_ky_truong',$historyCount);
        $this->invoice(2); $this->choose(2)->assertStatus(409);
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-06T09:00:00+07:00','file'=>$this->pdf()])->assertUnprocessable();
        $this->assertCount(3,DangKyTruong::find(1)->quy_trinh['hoc_phi']['files']);
    }
    public function test_switch_before_confirmation_isolates_downstream_and_preserves_proof():void {
        $this->invoice(1);$this->invoice(2);$this->choose(1)->assertOk();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()])->assertCreated();
        $old=DangKyTruong::find(1)->quy_trinh;
        $this->choose(2)->assertOk();
        $this->assertSame('NOT_STARTED',QuyTrinhTruong::stages($this->file->fresh())['DONG_HOC_PHI']['trang_thai']);
        $this->assertSame($old,DangKyTruong::find(1)->quy_trinh);
        $this->event(2,'XAC_NHAN_HOC_PHI',['ngay'=>'2026-02-05T09:00:00+07:00','chung_tu_id'=>$old['hoc_phi']['chung_tu_id']])->assertUnprocessable();
    }
    public function test_visa_failure_retry_and_actual_departure_history():void {
        $this->paid();
        $this->event(1,'NOP_VISA',['ngay'=>'2026-02-06T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'THU_MOI',['ngay'=>'2026-02-06T09:00:00+07:00'])->assertOk();
        $this->event(1,'NOP_VISA',['ngay'=>'2026-02-07T09:00:00+07:00'])->assertOk();
        $this->event(1,'KET_QUA_VISA',['trang_thai'=>'TRUOT','ngay'=>'2026-02-08T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'KET_QUA_VISA',['trang_thai'=>'TRUOT','ngay'=>'2026-02-08T09:00:00+07:00','ly_do'=>'Cần bổ sung'])->assertOk();
        $this->event(1,'NHAN_VISA',['ngay'=>'2026-02-09T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'NOP_VISA',['ngay'=>'2026-02-09T09:00:00+07:00','ly_do'=>'Đã bổ sung hồ sơ'])->assertOk();
        $this->event(1,'KET_QUA_VISA',['trang_thai'=>'DAU','ngay'=>'2026-02-10T09:00:00+07:00'])->assertOk();
        $this->assertSame(2,DangKyTruong::find(1)->quy_trinh['nop_visa']['lan']);
        $this->assertNull(DangKyTruong::find(1)->quy_trinh['nhan_visa']??null);
        $this->event(1,'NHAN_VISA',['ngay'=>'2026-02-11T09:00:00+07:00'])->assertOk();
        $this->assertNull(QuyTrinhTruong::stages($this->file->fresh())['XUAT_CANH']['trang_thai']);
        $this->event(1,'XUAT_CANH',['ngay'=>'2026-02-12T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'LICH_BAY',['ngay'=>'2027-02-12T09:00:00+07:00'])->assertOk();
        $this->assertSame('COMPLETED',QuyTrinhTruong::stages($this->file->fresh())['CHUAN_BI_XUAT_CANH']['trang_thai']);
        $this->assertSame('PROCESSING',QuyTrinhTruong::stages($this->file->fresh())['XUAT_CANH']['trang_thai']);
        $this->event(1,'XUAT_CANH',['ngay'=>'2027-02-12T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'XUAT_CANH',['ngay'=>'2026-02-12T09:00:00+07:00'])->assertOk();
        $this->assertSame('COMPLETED',QuyTrinhTruong::stages($this->file->fresh())['XUAT_CANH']['trang_thai']);
        $this->assertSame('TRUOT',json_decode(DB::table('lich_su_dang_ky_truong')->where('su_kien','KET_QUA_VISA')->orderBy('id')->first()->sau,true)['ket_qua_visa']['trang_thai']);
        $this->assertSame(2,DB::table('lich_su_dang_ky_truong')->where('su_kien','KET_QUA_VISA')->count());
    }
    public function test_bad_upload_and_stale_revision_have_no_side_effects():void {
        $this->invoice(1); $this->choose(1)->assertOk();
        $before=DB::table('lich_su_dang_ky_truong')->count();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>\Illuminate\Http\UploadedFile::fake()->createWithContent('fake.pdf','not pdf')])->assertUnprocessable();
        $this->event(1,'CHUNG_TU_HOC_PHI',['phien_ban'=>0,'ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()])->assertStatus(409);
        $this->assertSame($before,DB::table('lich_su_dang_ky_truong')->count());
        $this->assertSame([],Storage::disk('ho_so_private')->allFiles());
    }

    public function test_top_is_nullable_validated_admin_only_and_public():void {
        foreach ([1,2,3,null] as $top) {
            $this->callApi('PUT','/api/truong/1',['phan_loai_top'=>$top],$this->admin)->assertOk()->assertJsonPath('data.phan_loai_top',$top);
            $this->getJson('/api/public/truong')->assertOk()->assertJsonPath('data.items.0.phan_loai_top',$top);
        }
        foreach ([0,4,'abc',1.5] as $top) $this->callApi('PUT','/api/truong/1',['phan_loai_top'=>$top],$this->admin)->assertUnprocessable();
        foreach ([$this->staff,$this->student] as $u) $this->callApi('PUT','/api/truong/1',['phan_loai_top'=>1],$u)->assertForbidden();
        $this->assertNull(DB::table('truong')->where('id',1)->value('phan_loai_top'));
    }
    public function test_topik_backfill_only_adds_missing_rows_and_is_repeatable_in_ram():void {
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        DB::table('loai_giay_to')->where('id',6)->update(['ten_loai'=>'Chứng chỉ TOPIK']);
        DB::table('giay_to_ho_so')->where('id',6)->update(['yeu_cau_nop'=>true,'trang_thai'=>'SUBMITTED','ghi_chu'=>'Giữ nguyên']);
        $old=DB::table('giay_to_ho_so')->where('id',6)->first();
        DB::table('ho_so_du_hoc')->insert(['id'=>2,'hoc_sinh_id'=>1,'trang_thai'=>'DANG_XU_LY']);
        $migration=require database_path('migrations/2026_11_19_000001_add_school_journey.php');
        $migration->up(); $migration->up();
        $this->assertEquals($old,DB::table('giay_to_ho_so')->where('id',6)->first());
        $this->assertSame(1,DB::table('giay_to_ho_so')->where('ho_so_du_hoc_id',2)->where('loai_giay_to_id',6)->count());
        $this->assertSame(0,DB::table('giay_to_ho_so')->where('ho_so_du_hoc_id',2)->where('loai_giay_to_id',6)->value('yeu_cau_nop'));
        $this->assertSame(['dich_thuat'=>false,'cong_chung'=>false],config('buoc03.quy_dinh.CHUNG_CHI_TOPIK'));
    }
    public function test_hp_uses_existing_installments_once_on_invoice_and_visa_pass_without_receipts():void {
        $contract=$this->paymentFixture();
        $this->invoice(1);
        $this->assertSame(1,DB::table('lich_su_thanh_toan')->where('su_kien','DOT_SAN_SANG')->where('chi_tiet->dot',2)->count());
        $this->invoice(2);
        \App\Support\ThanhToanHp::notifyEligible($this->file->fresh());
        $this->assertSame(1,DB::table('lich_su_thanh_toan')->where('su_kien','DOT_SAN_SANG')->where('chi_tiet->dot',2)->count());
        // Fixture represents a separately confirmed HP installment 2; school journey never writes it.
        DB::table('thu_hop_dong')->insert(['hop_dong_id'=>$contract->id,'dot'=>2,'usd'=>1500,'xac_nhan_luc'=>'2026-02-04']);
        $receipts=DB::table('thu_hop_dong')->orderBy('id')->get()->toJson();
        $this->choose(1)->assertOk();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()])->assertCreated();
        $this->event(1,'XAC_NHAN_HOC_PHI',['ngay'=>'2026-02-05T09:00:00+07:00','chung_tu_id'=>DangKyTruong::find(1)->quy_trinh['hoc_phi']['chung_tu_id']])->assertOk();
        $this->event(1,'THU_MOI',['ngay'=>'2026-02-06T09:00:00+07:00'])->assertOk();
        $this->event(1,'NOP_VISA',['ngay'=>'2026-02-07T09:00:00+07:00'])->assertOk();
        $this->event(1,'KET_QUA_VISA',['trang_thai'=>'TRUOT','ngay'=>'2026-02-08T09:00:00+07:00','ly_do'=>'Bổ sung'])->assertOk();
        $this->assertSame(0,DB::table('lich_su_thanh_toan')->where('chi_tiet->dot',3)->count());
        $this->callApi('GET','/api/thanh-toan/cong-no?state=CHO_LAP_THONG_BAO',[],$this->admin)->assertOk()->assertJsonPath('data.total',0);
        $this->event(1,'NOP_VISA',['ngay'=>'2026-02-09T09:00:00+07:00','ly_do'=>'Đã bổ sung'])->assertOk();
        $payload=[...$this->payload(1,'KET_QUA_VISA'),'trang_thai'=>'DAU','ngay'=>'2026-02-10T09:00:00+07:00'];
        $this->journey('PATCH','/1/quy-trinh',$payload)->assertOk();
        $this->journey('PATCH','/1/quy-trinh',$payload)->assertOk();
        $this->assertSame(1,DB::table('lich_su_thanh_toan')->where('su_kien','DOT_SAN_SANG')->where('chi_tiet->dot',3)->count());
        $this->assertNull(DangKyTruong::find(1)->quy_trinh['nhan_visa']??null);
        $this->assertSame($receipts,DB::table('thu_hop_dong')->orderBy('id')->get()->toJson());
        $this->assertDatabaseCount('giao_dich_sepay',0);
        $this->assertDatabaseCount('thong_bao_thanh_toan',0);
        $this->callApi('GET','/api/thanh-toan/cong-no?state=CHO_LAP_THONG_BAO',[],$this->admin)->assertOk()->assertJsonPath('data.total',1)->assertJsonPath('data.data.0.cac_dot.2.co_the_lap',true);
        $this->assertDatabaseCount('thong_bao',4); // Admin + assigned Staff, once per eligible installment.
    }
    private function paymentFixture(): \App\Models\HopDong {
        $tables=[
            'hop_dong'=>['#ho_so_du_hoc_id','so_hop_dong','trang_thai','hoan_tat_luc','tong_usd','#phien_ban'],
            'thu_hop_dong'=>['#hop_dong_id','#dot','usd','xac_nhan_luc'],
            'thong_bao_thanh_toan'=>['#hop_dong_id','#lan','#dot'],
            'giao_dich_sepay'=>['#thong_bao_thanh_toan_id'],
            'lich_su_thanh_toan'=>['#ho_so_du_hoc_id','#thong_bao_thanh_toan_id','#giao_dich_sepay_id','#nguoi_thuc_hien_id','su_kien','noi_dung','chi_tiet','#cong_khai'],
        ];
        foreach($tables as $name=>$columns) \Illuminate\Support\Facades\Schema::create($name,function(\Illuminate\Database\Schema\Blueprint $t)use($columns){
            $t->id();foreach($columns as $c)str_starts_with($c,'#')?$t->integer(substr($c,1))->nullable():$t->text($c)->nullable();$t->timestamps();
        });
        \Illuminate\Support\Facades\Schema::table('thong_bao',fn(\Illuminate\Database\Schema\Blueprint $t)=>$t->integer('lich_su_thanh_toan_id')->nullable());
        config(['payments.mode'=>'simulation','payments.webhook_auth'=>'hmac','payments.webhook_secret'=>str_repeat('test-',10),'payments.account_number'=>'0000000000','payments.account_name'=>'TEST ONLY','payments.gateway'=>'MBBank']);
        $c=\App\Models\HopDong::create(['ho_so_du_hoc_id'=>1,'so_hop_dong'=>'TEST-ONLY','trang_thai'=>'HOAN_TAT','hoan_tat_luc'=>'2026-01-01','tong_usd'=>4500,'phien_ban'=>1]);
        DB::table('thu_hop_dong')->insert(['hop_dong_id'=>$c->id,'dot'=>1,'usd'=>1500,'xac_nhan_luc'=>'2026-01-01']);
        return $c;
    }
    public function test_old_milestones_are_preserved_and_legacy_writes_cannot_bypass_school_lock():void {
        DB::table('tien_do_ho_so')->where('id',106)->update(['trang_thai'=>'COMPLETED','ngay_bat_dau'=>'2026-02-04','ngay_hoan_thanh'=>'2026-02-04']);
        $this->journey('GET','/quy-trinh')->assertOk()->assertJsonPath('data.can_ra_soat_du_lieu_cu',true)->assertJsonPath('data.can_cap_nhat',false)->assertJsonPath('data.buoc.DONG_HOC_PHI.trang_thai','COMPLETED');
        $before=DB::table('tien_do_ho_so')->get()->toJson();
        $this->event(1,'NOP_HO_SO',['ngay'=>'2026-02-05T09:00:00+07:00'])->assertUnprocessable();
        $this->choose(1)->assertConflict();
        $this->assertSame($before,DB::table('tien_do_ho_so')->get()->toJson());
    }

    public function test_real_step03_completion_opens_submission_and_topik_is_optional():void {
        $this->completeDocuments();
        $this->event(1,'NOP_HO_SO',['ngay'=>'2026-01-20T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'NOP_HO_SO',['ngay'=>'2026-02-01T09:00:00+07:00'])->assertOk();
        $this->callApi('GET','/api/ho-so-du-hoc/1/tien-do')->assertOk()
            ->assertJsonPath('data.items.3.quy_trinh_truong',true)
            ->assertJsonPath('data.items.3.can_cap_nhat',false)
            ->assertJsonPath('data.items.3.trang_thai_hieu_luc','COMPLETED');
        $topik=collect(\App\Support\QuyTrinhBuoc03::review($this->file)['items'])->firstWhere('id',6);
        $this->assertFalse($topik['yeu_cau_nop']);
        $this->assertFalse($topik['thuoc_bo_tem']);
    }

    public function test_upload_retry_is_idempotent_and_failed_transaction_removes_only_new_file():void {
        $this->invoice(1);$this->choose(1)->assertOk();
        $payload=[...$this->payload(1,'CHUNG_TU_HOC_PHI'),'ngay'=>'2026-02-04T09:00:00+07:00'];
        $this->journey('POST','/1/quy-trinh/tep',[...$payload,'file'=>$this->pdf('same')])->assertCreated();
        $this->journey('POST','/1/quy-trinh/tep',[...$payload,'file'=>$this->pdf('same')])->assertCreated();
        $this->assertCount(1,DangKyTruong::find(1)->quy_trinh['hoc_phi']['files']);
        $this->assertCount(1,Storage::disk('ho_so_private')->allFiles());
        $this->journey('POST','/1/quy-trinh/tep',[...$payload,'file'=>$this->pdf('different')])->assertConflict();
        $old=Storage::disk('ho_so_private')->allFiles();
        $before=DangKyTruong::find(1)->getAttributes();
        // A failing history insert after saving bytes must roll back row and remove only new bytes.
        DB::statement("CREATE TRIGGER test_fail_journey BEFORE INSERT ON lich_su_dang_ky_truong BEGIN SELECT RAISE(ABORT, 'test rollback'); END");
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T10:00:00+07:00','file'=>$this->pdf('new')])->assertStatus(503);
        $this->assertSame($old,Storage::disk('ho_so_private')->allFiles());
        $this->assertSame($before,DangKyTruong::find(1)->getAttributes());
    }
    public function test_permission_scope_and_old_endpoints_cannot_overwrite_paid_school():void {
        $this->paid();
        $payload=['trang_thai_hien_tai'=>'DA_NOP','trang_thai'=>'TRUOT','ngay_ket_qua'=>'2026-02-06T09:00:00+07:00','noi_dung_ket_qua'=>'Thử ghi đè'];
        $old=DangKyTruong::find(1)->getAttributes();
        $this->journey('PATCH','/1/ket-qua',$payload)->assertConflict();
        $this->callApi('PATCH','/api/ho-so-du-hoc/1/buoc-02',['phien_ban'=>0,'thao_tac'=>'DUNG_THEO_DUOI','dang_ky_id'=>1,'ly_do'=>'Thử dừng'])->assertConflict();
        $this->assertSame($old,DangKyTruong::find(1)->getAttributes());
        foreach ([$this->otherStaff,$this->otherStudent] as $u) $this->journey('GET','/quy-trinh',[],$u)->assertNotFound();
        $this->choose(1,$this->student)->assertConflict();
        $this->event(2,'NOP_HO_SO',['ngay'=>'2026-02-07T09:00:00+07:00'],$this->otherStaff)->assertNotFound();
        $this->staff->forceFill(['trang_thai'=>'KHOA'])->save();
        $this->event(1,'THU_MOI',['ngay'=>'2026-02-07T09:00:00+07:00'])->assertUnauthorized();
    }
    public function test_all_legacy_school_writers_preserve_confirmed_school_and_history():void {
        $this->paid();$this->invoice(2);
        $tables=['ho_so_du_hoc','dang_ky_truong','lich_su_chon_truong','lich_su_dang_ky_truong','tien_do_ho_so'];
        $before=[];foreach($tables as $table)$before[$table]=DB::table($table)->orderBy('id')->get()->toJson();
        foreach([$this->admin,$this->staff] as $user) {
            foreach([2,null] as $target) $this->journey('PATCH','/lua-chon-chinh-thuc',[
                'dang_ky_truong_id'=>$target,'phien_ban_lua_chon'=>(int)$this->file->lichSuChonTruong()->max('id'),
                'chuong_trinh_hien_tai_id'=>1,'ly_do'=>'Thử đổi hoặc bỏ trường đã khóa'
            ],$user)->assertConflict();
            $this->journey('PATCH','/1/ghi-nhan',['phien_ban_cap_nhat'=>1,'trang_thai_hien_tai'=>'DA_NOP','trang_thai'=>'TRUOT',
                'ngay_ket_qua'=>'2026-02-06T09:00:00+07:00','noi_dung_ket_qua'=>'Thử ghi đè'],$user)->assertConflict();
            $this->journey('PATCH','/1/ghi-nhan',['chi_trang_thai'=>true,'phien_ban_cap_nhat'=>1,'trang_thai_hien_tai'=>'DA_NOP','trang_thai'=>'DA_NOP',
                'ngay_nop'=>'2026-02-02T09:00:00+07:00'],$user)->assertConflict();
            $this->journey('PATCH','/1/rut',['ly_do'=>'Thử rút trường'],$user)->assertConflict();
        }
        foreach($tables as $table)$this->assertSame($before[$table],DB::table($table)->orderBy('id')->get()->toJson(),$table);
        $this->assertSame(1,QuyTrinhTruong::official($this->file->fresh())->id);
    }
    public function test_migration_creates_missing_structure_and_keeps_existing_data_in_ram():void {
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        \Illuminate\Support\Facades\Schema::table('lich_su_dang_ky_truong', function ($t) {
            $t->dropUnique('journey_request_unique'); $t->dropUnique('journey_revision_unique');
            $t->dropColumn(['ma_yeu_cau','phien_ban','dau_vao_sha256','truoc','sau']);
        });
        \Illuminate\Support\Facades\Schema::table('dang_ky_truong',fn($t)=>$t->dropColumn(['quy_trinh','phien_ban_quy_trinh']));
        \Illuminate\Support\Facades\Schema::table('truong',fn($t)=>$t->dropColumn('phan_loai_top'));
        $before=DB::table('dang_ky_truong')->orderBy('id')->get()->toJson();
        $schools=DB::table('truong')->orderBy('id')->get()->toJson();
        $migration=require database_path('migrations/2026_11_19_000001_add_school_journey.php');
        $migration->up();$migration->up();
        $this->assertTrue(QuyTrinhTruong::ready());
        $this->assertSame(3,DB::table('dang_ky_truong')->count());
        $this->assertSame($before,DB::table('dang_ky_truong')->orderBy('id')->get()->map(fn($r)=>collect($r)->except(['quy_trinh','phien_ban_quy_trinh']))->toJson());
        $this->assertSame($schools,DB::table('truong')->orderBy('id')->get()->map(fn($r)=>collect($r)->except('phan_loai_top'))->toJson());
        $this->assertSame(0,DB::table('dang_ky_truong')->where('id',1)->value('phien_ban_quy_trinh'));
    }

    public function test_topik_uses_shared_checklist_upload_review_and_paper_without_translation_or_stamps():void {
        DB::table('giay_to_ho_so')->where('id',6)->update(['yeu_cau_nop'=>false]);
        $items=\App\Models\GiayToHoSo::all()->map(fn($r)=>[...$this->revision($r->id),'yeu_cau_nop'=>true])->all();
        $this->api('PATCH','/checklist',['items'=>$items])->assertOk();
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([6]),$this->admin)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([6]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(6,1)]])->assertOk();
        $topik=collect(\App\Support\QuyTrinhBuoc03::review($this->file)['items'])->firstWhere('id',6);
        $this->assertTrue($topik['yeu_cau_nop']);
        $this->assertSame('NOT_APPLICABLE',$topik['dich_thuat_cong_chung']);
        $this->assertFalse($topik['thuoc_bo_tem']);
        $this->assertTrue($topik['hoan_thanh']);
        $doc=\App\Models\GiayToHoSo::find(6);$version=$doc->phien_ban_hien_tai_id;
        $items=\App\Models\GiayToHoSo::all()->map(fn($r)=>[...$this->revision($r->id),'yeu_cau_nop'=>$r->id!==6])->all();
        $this->api('PATCH','/checklist',['items'=>$items])->assertOk();
        $this->assertSame($version,\App\Models\GiayToHoSo::find(6)->phien_ban_hien_tai_id);
        $this->api('GET','/6/phien-ban/'.$version.'/file',[],$this->student)->assertNotFound();
        $this->api('GET','/6/phien-ban/'.$version.'/file',[],$this->admin)->assertOk();
    }
    public function test_unified_history_keeps_legacy_api_and_one_row_per_request():void {
        $oldId=DB::table('lich_su_dang_ky_truong')->insertGetId(['dang_ky_truong_id'=>1,'su_kien'=>'TAO','trang_thai_sau'=>'CHUAN_BI','nguoi_thuc_hien_id'=>$this->staff->id,'created_at'=>now()]);
        $old=(array)DB::table('lich_su_dang_ky_truong')->find($oldId);
        $this->completeDocuments();
        $payload=[...$this->payload(1,'NOP_HO_SO'),'ngay'=>'2026-02-01T09:00:00+07:00'];
        $this->journey('PATCH','/1/quy-trinh',$payload)->assertOk();
        $this->journey('PATCH','/1/quy-trinh',$payload)->assertOk();
        $this->assertSame($old,(array)DB::table('lich_su_dang_ky_truong')->find($oldId));
        $this->assertDatabaseCount('lich_su_dang_ky_truong',2);
        $row=DB::table('lich_su_dang_ky_truong')->where('ma_yeu_cau',$payload['ma_yeu_cau'])->first();
        $this->assertSame('CHUAN_BI',$row->trang_thai_truoc);$this->assertSame('DA_NOP',$row->trang_thai_sau);
        $this->assertSame($this->staff->id,$row->nguoi_thuc_hien_id);$this->assertNotNull($row->created_at);
        $this->assertSame(1,$row->phien_ban);$this->assertSame([],json_decode($row->truoc,true));
        $this->assertSame('CHUA_XAC_DINH',json_decode($row->sau,true)['phong_van']['yeu_cau']);
        foreach([$this->admin,$this->staff,$this->student] as $user) {
            $this->journey('GET','/1/lich-su',[],$user)->assertOk()->assertJsonPath('data.items.0.su_kien','GHI_NHAN_NOP_THU_CONG')->assertJsonPath('data.pagination.total',2);
            $this->journey('GET','/1/quy-trinh/lich-su',[],$user)->assertOk()->assertJsonCount(1,'data.items')->assertJsonPath('data.items.0.su_kien','NOP_HO_SO');
        }
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'KHONG'])->assertOk();
        $this->event(1,'TUYEN_SINH',['trang_thai'=>'DAU','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->journey('GET','/1/lich-su')->assertOk()->assertJsonPath('data.items.0.su_kien','CAP_NHAT_KET_QUA')->assertJsonPath('data.pagination.total',3);
        foreach([$this->admin,$this->staff,$this->student] as $user) {
            $items=$this->callApi('GET','/api/ho-so-du-hoc/1/nhat-ky',[],$user)->assertOk()->json('data.items');
            $school=collect($items)->filter(fn($e)=>str_starts_with($e['key'],'registration-'));
            $this->assertCount(3,$school);
            $this->assertStringContainsString('Ghi nhận kết quả tuyển sinh',$school->first()['noi_dung']);
        }
    }

    public function test_waiting_states_follow_each_school_prerequisites_for_every_role():void {
        foreach ([$this->admin,$this->staff,$this->student] as $user) {
            $data=$this->journey('GET','/quy-trinh',[],$user)->assertOk()->json('data');
            foreach ($data['buoc'] as $stage) {
                $this->assertNull($stage['trang_thai']); $this->assertNull($stage['nhan']);
            }
        }
        $this->completeDocuments();
        foreach ([$this->admin,$this->staff,$this->student] as $user) {
            $this->journey('GET','/quy-trinh',[],$user)->assertOk()
                ->assertJsonPath('data.buoc.NOP_HO_SO_TRUONG.nhan','Chờ nộp hồ sơ')
                ->assertJsonPath('data.buoc.PHONG_VAN_TRUONG.trang_thai',null);
        }
        $this->event(2,'NOP_HO_SO',['ngay'=>'2026-02-01T09:00:00+07:00'])->assertOk();
        $this->event(2,'PHONG_VAN',['yeu_cau'=>'KHONG'])->assertOk();
        $this->journey('GET','/quy-trinh')->assertOk()
            ->assertJsonPath('data.items.0.buoc.PHONG_VAN_TRUONG.trang_thai',null)
            ->assertJsonPath('data.items.1.buoc.PHONG_VAN_TRUONG.trang_thai','PROCESSING')
            ->assertJsonPath('data.items.1.buoc.NHAN_INVOICE.nhan',null)
            ->assertJsonPath('data.buoc.DONG_HOC_PHI.trang_thai',null);
    }

}
