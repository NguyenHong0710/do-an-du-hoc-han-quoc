<?php
namespace Tests\Feature;
use App\Models\DangKyTruong;
use Illuminate\Support\Facades\DB;
use Tests\Support\SchoolJourneyTestCase;

class TuitionSelectionTest extends SchoolJourneyTestCase
{
    public function test_tuition_review_states_cannot_be_used_as_interview_states():void {
        $this->submitted(1);
        foreach(['CAN_BO_SUNG','DA_NOP'] as $status)$this->event(1,'PHONG_VAN',['yeu_cau'=>'CO','trang_thai'=>$status])->assertUnprocessable();
        $this->assertDatabaseCount('lich_su_dang_ky_truong',0);
        $this->invoice(1);
        foreach([$this->otherStaff,$this->otherStudent] as $user)$this->choose(1,$user)->assertNotFound();
    }
    public function test_admission_and_invoice_are_independent_gates_and_student_selection_is_not_official():void {
        $this->submitted(1);
        $this->event(1,'PHONG_VAN',['yeu_cau'=>'KHONG'])->assertOk();
        $this->event(1,'INVOICE',['ngay'=>'2026-02-03T09:00:00+07:00'])->assertUnprocessable();
        $this->choose(1,$this->student)->assertUnprocessable();
        $this->event(1,'TUYEN_SINH',['trang_thai'=>'DAU','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->journey('GET','/quy-trinh')->assertJsonPath('data.items.0.buoc.NHAN_INVOICE.nhan','Chờ Invoice');
        $this->choose(1,$this->student)->assertUnprocessable();
        $this->event(1,'INVOICE',['ngay'=>'2026-02-03T09:00:00+07:00'])->assertOk();
        $this->choose(1,$this->student)->assertOk();
        $this->journey('GET','/quy-trinh')->assertJsonPath('data.dang_chon_id',1)->assertJsonPath('data.chinh_thuc_id',null)->assertJsonPath('data.buoc.NHAN_CODE_THU_MOI.nhan',null);
        $this->assertNull($this->file->refresh()->chuong_trinh_truong_id);
        $this->submitted(2);
        $this->event(2,'TUYEN_SINH',['trang_thai'=>'TRUOT','ngay'=>'2026-02-02T09:00:00+07:00','ly_do'=>'Không đạt'])->assertOk();
        $this->event(2,'INVOICE',['ngay'=>'2026-02-03T09:00:00+07:00'])->assertUnprocessable();
        $this->choose(2,$this->student)->assertUnprocessable();
    }
    public function test_supplement_and_upload_on_behalf_keep_versions_and_only_confirmation_locks_school():void {
        $this->invoice(1);$this->invoice(2);$this->choose(1,$this->student)->assertOk();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf('first')],$this->student)->assertCreated();
        $first=DangKyTruong::find(1)->quy_trinh['hoc_phi']['chung_tu_id'];
        $review=['chung_tu_id'=>$first,'trang_thai'=>'CAN_BO_SUNG','ly_do'=>'Bổ sung chứng từ rõ số tiền'];
        $this->event(1,'XAC_NHAN_HOC_PHI',$review,$this->student)->assertForbidden();
        $this->event(1,'XAC_NHAN_HOC_PHI',$review,$this->admin)->assertOk();
        $this->assertSame('CAN_BO_SUNG',DangKyTruong::find(1)->quy_trinh['hoc_phi']['trang_thai']);
        $this->assertNull($this->file->refresh()->chuong_trinh_truong_id);
        $this->event(1,'XAC_NHAN_HOC_PHI',['chung_tu_id'=>$first,'ngay'=>'2026-02-05T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T10:00:00+07:00','file'=>$this->pdf('second')],$this->staff)->assertCreated();
        $state=DangKyTruong::find(1)->quy_trinh['hoc_phi'];
        $this->assertCount(2,$state['files']);$this->assertArrayNotHasKey('yeu_cau_bo_sung',$state);
        $this->assertSame('STUDENT',$state['files'][0]['nguoi_tai']['vai_tro']);$this->assertSame('STAFF',$state['files'][1]['nguoi_tai']['vai_tro']);
        $this->event(1,'XAC_NHAN_HOC_PHI',['chung_tu_id'=>$first,'ngay'=>'2026-02-05T09:00:00+07:00'])->assertUnprocessable();
        $this->event(1,'XAC_NHAN_HOC_PHI',['chung_tu_id'=>$state['chung_tu_id'],'ngay'=>'2026-02-05T09:00:00+07:00'],$this->admin)->assertOk();
        $this->assertSame(1,$this->file->refresh()->chuong_trinh_truong_id);
        $this->assertSame('ADMIN',DangKyTruong::find(1)->quy_trinh['hoc_phi']['nguoi_xac_nhan']['vai_tro']);
        foreach([$this->admin,$this->staff,$this->student] as $user)$this->choose(2,$user)->assertStatus(409);
        $this->event(1,'THU_MOI',['ngay'=>'2026-02-06T09:00:00+07:00'])->assertOk();
        $history=$this->journey('GET','/1/quy-trinh/lich-su')->assertOk()->json('data.items');
        $this->assertTrue(collect($history)->contains(fn($e)=>($e['sau']['hoc_phi']['trang_thai']??null)==='CAN_BO_SUNG'));
        $this->assertTrue(collect($history)->every(fn($e)=>isset($e['nguoi_thuc_hien']['vai_tro'])));
        $this->assertTrue(collect($history)->every(fn($e)=>str_ends_with($e['created_at'],'Z')));
        $journal=$this->callApi('GET','/api/ho-so-du-hoc/1/nhat-ky')->assertOk()->json('data.items');
        $this->assertTrue(collect($journal)->contains(fn($e)=>str_contains($e['noi_dung'],'Yêu cầu bổ sung chứng từ học phí')));
    }
    public function test_switching_away_and_back_preserves_proofs_but_rejects_old_confirmation():void {
        $this->invoice(1);$this->invoice(2);$this->choose(1,$this->student)->assertOk();
        $this->event(1,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()],$this->student)->assertCreated();
        $state=DangKyTruong::find(1)->quy_trinh;
        $stale=[...$this->payload(1,'XAC_NHAN_HOC_PHI'),'chung_tu_id'=>$state['hoc_phi']['chung_tu_id'],'ngay'=>'2026-02-05T09:00:00+07:00'];
        $this->choose(2,$this->staff)->assertOk();$this->choose(1,$this->student)->assertOk();
        $this->journey('PATCH','/1/quy-trinh',$stale,$this->admin)->assertStatus(409);
        $this->assertSame($state,DangKyTruong::find(1)->quy_trinh);$this->assertNull($this->file->refresh()->chuong_trinh_truong_id);
        $this->assertDatabaseCount('lich_su_chon_truong',3);
        $this->event(1,'XAC_NHAN_HOC_PHI',['chung_tu_id'=>$state['hoc_phi']['chung_tu_id'],'ngay'=>'2026-02-05T09:00:00+07:00'],$this->staff)->assertOk();
    }
}
