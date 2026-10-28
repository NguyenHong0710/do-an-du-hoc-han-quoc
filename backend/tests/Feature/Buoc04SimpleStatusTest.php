<?php
namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\LichSuDangKyTruong;
use App\Support\Buoc02;
use Illuminate\Support\Facades\DB;

class Buoc04SimpleStatusTest extends \Tests\Support\Buoc02TestCase
{
    private function choices(bool $ready = true): array
    {
        $url = '/ho-so-du-hoc/'.$this->file->id.'/buoc-02';
        $this->api('PATCH', $url, ['thao_tac'=>'LUU','phien_ban'=>Buoc02::stage($this->file)->phien_ban,'chuong_trinh_ids'=>[2,1]], $this->student)->assertOk();
        $rows = DangKyTruong::orderBy('thu_tu_uu_tien')->get();
        foreach ($rows as $row) $this->api('PATCH', $url, ['thao_tac'=>'DUYET','phien_ban'=>Buoc02::stage($this->file)->phien_ban,'dang_ky_id'=>$row->id], $this->staff)->assertOk();
        if ($ready) {
            $this->choose()->assertOk(); $this->readyPaper(); $this->receive()->assertOk(); $this->stage('HOAN_THIEN_HO_SO')->assertOk();
        }
        return $rows->all();
    }
    private function payload($row, string $state): array
    {
        return ['chi_trang_thai'=>true,'trang_thai_hien_tai'=>$row->fresh()->trang_thai,'trang_thai'=>$state,'phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),
            ...($row->fresh()->trang_thai === 'CHUAN_BI' ? ['ngay_nop'=>now()->toIso8601String()] : []),
            ...(in_array($state,['DAU','TRUOT'],true) ? ['ngay_ket_qua'=>now()->toIso8601String()] : [])];
    }
    private function change($row, string $state, $user = null, array $extra = [])
    {
        return $this->api('PATCH', $this->path().'/'.$row->id.'/ghi-nhan', [...$this->payload($row,$state),...$extra], $user??$this->staff);
    }
    public function test_independent_priority_order_no_calendar_or_concurrent_school_limit_and_shared_role_state(): void
    {
        [$one,$two] = $this->choices();
        DB::table('chuong_trinh_truong')->update(['ngay_mo_don'=>now()->addMonth()->toDateString(),'han_nop_ho_so'=>now()->addMonths(2)->toDateString()]);
        $this->change($two,'DA_NOP')->assertOk();
        $this->assertSame('CHUAN_BI',$one->fresh()->trang_thai);
        $this->change($one,'DA_NOP',$this->admin)->assertOk();
        $this->assertCount(2,Buoc02::occupied($this->file));
        $this->assertSame(1,(int)$this->file->fresh()->gioi_han_truong_dang_nop);
        $submitted=$one->fresh()->ngay_nop;
        $this->change($one,'DAU')->assertOk();$this->change($two,'TRUOT',$this->admin)->assertOk();
        $this->assertEquals($submitted,$one->fresh()->ngay_nop);
        foreach ([$this->student,$this->staff,$this->admin] as $user) {
            $items=$this->api('GET',$this->path().'?buoc_04=1',[],$user)->assertOk()->json('data.items');
            $this->assertSame([$one->id,$two->id],array_column($items,'id'));
            $this->assertSame(['DAU','TRUOT'],array_column($items,'trang_thai'));
        }
        $this->assertSame(3,$one->lichSu()->count());$this->assertSame(3,$two->lichSu()->count());
        $this->assertDatabaseCount('lan_nop_ho_so_truong',0);
        $this->assertDatabaseCount('yeu_cau_giay_to_truong',0);
    }
    public function test_document_gate_approval_permissions_and_closed_dossier_cannot_be_bypassed(): void
    {
        [$one,$two]=$this->choices(false);
        $this->change($one,'DA_NOP',$this->student)->assertForbidden();
        $this->change($one,'DA_NOP',$this->account('STAFF'))->assertNotFound();
        $this->change($one,'DA_NOP',$this->account('STUDENT'))->assertForbidden();
        $this->change($one,'DA_NOP')->assertUnprocessable()->assertJsonValidationErrors('buoc_03');
        $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->stage('HOAN_THIEN_HO_SO')->assertOk();
        $two->refresh()->forceFill(['trang_thai_phe_duyet'=>'CHO_DUYET','nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null])->save();
        $this->change($two,'DA_NOP')->assertConflict();
        $this->file->update(['trang_thai'=>'DA_DONG']);
        $this->change($one,'DA_NOP',$this->admin)->assertConflict();
        $this->assertNull($one->fresh()->ngay_nop);$this->assertNull($two->fresh()->ngay_nop);
    }
    public function test_invalid_transition_duplicates_stale_and_missing_dates_do_not_overwrite_history(): void
    {
        [$one]=$this->choices();
        $this->change($one,'DAU')->assertUnprocessable();
        $this->change($one,'CHO_PHONG_VAN')->assertUnprocessable();
        $this->change($one,'DA_NOP',null,['ngay_nop'=>null])->assertUnprocessable()->assertJsonValidationErrors('ngay_nop');
        $payload=$this->payload($one,'DA_NOP');
        $this->change($one,'DA_NOP')->assertOk();
        $this->api('PATCH',$this->path().'/'.$one->id.'/ghi-nhan',$payload,$this->staff)->assertConflict();
        $this->change($one,'DA_NOP')->assertConflict();
        $this->change($one,'CHUAN_BI')->assertUnprocessable();
        $this->change($one,'DAU')->assertOk();
        $snapshot=$one->fresh()->getAttributes();
        $this->change($one,'TRUOT')->assertUnprocessable();
        $this->assertSame($snapshot,$one->fresh()->getAttributes());$this->assertSame(3,$one->lichSu()->count());
    }
    public function test_status_write_rolls_back_if_history_fails_and_can_retry(): void
    {
        [$one]=$this->choices();$before=$one->fresh()->getAttributes();$count=$one->lichSu()->count();
        LichSuDangKyTruong::creating(fn()=>throw new \RuntimeException('Simulated history failure'));
        try {$this->change($one,'DA_NOP')->assertStatus(500);} finally {LichSuDangKyTruong::flushEventListeners();}
        $this->assertSame($before,$one->fresh()->getAttributes());$this->assertSame($count,$one->lichSu()->count());
        $this->change($one,'DA_NOP')->assertOk();
    }
    public function test_legacy_interview_and_submitted_state_survive_document_changes_and_result_update(): void
    {
        [$one,$two]=$this->choices();$this->change($one,'DA_NOP')->assertOk();
        $submitted=$one->fresh()->ngay_nop;$interview=now()->addWeek()->startOfSecond();
        $this->api('PATCH',$this->path().'/'.$one->id.'/ghi-nhan',[
            'phien_ban_cap_nhat'=>(int)$one->lichSu()->max('id'),'trang_thai_hien_tai'=>'DA_NOP','trang_thai'=>'CHO_PHONG_VAN','ngay_phong_van'=>$interview->toIso8601String(),
        ],$this->staff)->assertOk();
        $history=$one->lichSu()->orderBy('id')->get()->toJson();
        $this->approvedFile();
        $this->assertFalse($this->review()['hoan_thanh']);
        $this->change($two,'DA_NOP')->assertUnprocessable();
        $this->change($one,'DAU')->assertOk();
        $this->assertEquals($submitted,$one->fresh()->ngay_nop);$this->assertEquals($interview,$one->fresh()->ngay_phong_van);
        $this->assertSame($history,$one->lichSu()->orderBy('id')->limit(3)->get()->toJson());
        $this->assertSame('CHUAN_BI',$two->fresh()->trang_thai);
    }

    public function test_actual_past_dates_are_persisted_independently_and_read_by_all_roles(): void
    {
        [$one,$two]=$this->choices();
        $submitted=now()->addHour()->startOfSecond();$result=$submitted->copy()->addDay();
        $this->travelTo($result->copy()->addDays(2));
        $this->change($one,'DA_NOP',null,['ngay_nop'=>$submitted->toIso8601String()])->assertOk();
        $this->change($two,'DA_NOP',$this->admin,['ngay_nop'=>$submitted->copy()->addHours(2)->toIso8601String()])->assertOk();
        $this->change($one,'DAU',$this->admin,['ngay_ket_qua'=>$result->toIso8601String()])->assertOk();
        $this->change($two,'TRUOT',null,['ngay_ket_qua'=>$result->copy()->addHours(3)->toIso8601String()])->assertOk();
        foreach([$this->student,$this->staff,$this->admin] as $user){
            $items=collect($this->api('GET',$this->path().'?buoc_04=1',[],$user)->assertOk()->json('data.items'))->keyBy('id');
            $this->assertTrue($submitted->equalTo($items[$one->id]['ngay_nop']));
            $this->assertTrue($result->equalTo($items[$one->id]['ngay_ket_qua']));
            $this->assertTrue($submitted->copy()->addHours(2)->equalTo($items[$two->id]['ngay_nop']));
            $this->assertTrue($result->copy()->addHours(3)->equalTo($items[$two->id]['ngay_ket_qua']));
        }
        $this->assertTrue($submitted->equalTo($one->lichSu()->where('su_kien','GHI_NHAN_NOP_THU_CONG')->first()->ngay_nop_thuc_te));
        $this->assertTrue($result->equalTo($one->lichSu()->where('su_kien','CAP_NHAT_KET_QUA')->first()->ngay_ket_qua));
    }

    public function test_missing_invalid_future_or_out_of_order_dates_are_rejected_without_writes(): void
    {
        [$one]=$this->choices();$history=$one->lichSu()->count();
        foreach([null,'2026-02-30T10:00:00+07:00',now()->addDay()->toIso8601String(),now()->subDay()->toIso8601String()] as $date){
            $this->change($one,'DA_NOP',null,['ngay_nop'=>$date])->assertUnprocessable();
            $this->assertNull($one->fresh()->ngay_nop);$this->assertSame($history,$one->lichSu()->count());
        }
        $this->change($one,'DA_NOP')->assertOk();$before=$one->fresh()->getAttributes();
        foreach([null,'invalid',now()->addDay()->toIso8601String(),now()->subSecond()->toIso8601String()] as $date){
            $this->change($one,'DAU',null,['ngay_ket_qua'=>$date])->assertUnprocessable()->assertJsonValidationErrors('ngay_ket_qua');
            $this->assertSame($before,$one->fresh()->getAttributes());
        }
        $this->change($one,'DAU',null,['ngay_nop'=>now()->toIso8601String()])->assertUnprocessable();
        $this->change($one,'DAU',$this->student)->assertForbidden();
        $this->change($one,'TRUOT',$this->account('STAFF'))->assertNotFound();
    }

    public function test_result_and_dates_roll_back_when_history_write_fails(): void
    {
        [$one]=$this->choices();$this->change($one,'DA_NOP')->assertOk();
        $before=$one->fresh()->getAttributes();$history=$one->lichSu()->count();
        LichSuDangKyTruong::creating(fn()=>throw new \RuntimeException('Simulated history failure'));
        try {$this->change($one,'DAU')->assertStatus(500);} finally {LichSuDangKyTruong::flushEventListeners();}
        $this->assertSame($before,$one->fresh()->getAttributes());$this->assertSame($history,$one->lichSu()->count());
        $this->change($one,'TRUOT')->assertOk();
    }

    public function test_existing_history_constraint_blocks_result_correction_without_schema_change(): void
    {
        [$one]=$this->choices();$this->change($one,'DA_NOP')->assertOk();$this->change($one,'DAU')->assertOk();
        $this->expectException(\Illuminate\Database\QueryException::class);
        $this->expectExceptionMessage('CHECK constraint failed');
        // Prove the blocker on isolated SQLite using the existing production CHECK expression.
        $one->lichSu()->create(['su_kien'=>'CAP_NHAT_KET_QUA','trang_thai_truoc'=>'DAU','trang_thai_sau'=>'TRUOT',
            'ngay_ket_qua'=>now(),'noi_dung_ket_qua'=>'Đính chính kết quả','nguoi_thuc_hien_id'=>$this->admin->id]);
    }
}
