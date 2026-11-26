<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\Support\TiepNhanTestCase;

class Buoc03DefaultStampTest extends TiepNhanTestCase
{
    private function pair(): array
    {
        config(['buoc03' => require config_path('buoc03.php')]);
        DB::table('loai_giay_to')->where('id', 1)->update(['ma_loai' => 'HOC_BA']);
        DB::table('loai_giay_to')->insert(['id' => 2, 'ma_loai' => 'BANG_TOT_NGHIEP', 'ten_loai' => 'Bằng tốt nghiệp']);
        $second = $this->file->giayToHoSo()->create(['loai_giay_to_id' => 2]);
        $this->choose()->assertOk();
        return [$this->doc, $second];
    }

    private function batch($user = null)
    {
        return $this->api('PATCH', $this->base().'/dich-thuat-cong-chung', [
            'items' => $this->file->giayToHoSo()->orderBy('id')->get()->map(fn ($doc) => [
                'id' => $doc->id, 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id'),
            ])->all(),
            'trang_thai' => 'COMPLETED',
        ], $user ?? $this->staff);
    }

    public function test_existing_slots_with_university_guidance_complete_without_stamp_selection_and_keep_safety_gates(): void
    {
        $pair = $this->pair();
        $guides = ['Yêu cầu nộp bảng điểm đại học thay cho học bạ THPT.', 'Yêu cầu nộp bằng tốt nghiệp đại học thay cho bằng tốt nghiệp THPT.'];
        foreach ($pair as $i => $doc) {
            $this->doc = $doc;
            $this->requestDoc()->assertOk();
            $this->approvedFile();
            $this->requestPaper(['huong_dan_nop' => $guides[$i].' Ba bản sao công chứng.'])->assertOk();
            $this->receive(2, true)->assertOk();
            $this->batch()->assertUnprocessable();
            $this->receive(3, false)->assertOk();
            $this->batch()->assertUnprocessable();
            $this->receive(3, true)->assertOk();
        }
        $this->stage('XIN_TEM_VANG')->assertUnprocessable();
        $this->batch($this->student)->assertForbidden();
        $this->batch($this->account('STAFF'))->assertNotFound();
        $this->batch()->assertOk();
        $count = DB::table('lich_su_giay_to')->count();
        $this->batch()->assertOk();
        $this->assertSame($count, DB::table('lich_su_giay_to')->count());
        $this->stage('XIN_TEM_TIM')->assertUnprocessable();
        $this->stage('XIN_TEM_VANG', 'COMPLETED', [], $this->student)->assertForbidden();
        $this->stage('XIN_TEM_VANG', 'COMPLETED', [], $this->account('STAFF'))->assertNotFound();
        $this->stage('XIN_TEM_VANG')->assertOk();
        $this->stage('XIN_TEM_TIM', 'COMPLETED', [], $this->admin)->assertOk();
        $this->stage('HOAN_THIEN_HO_SO')->assertOk();
        foreach ([$this->student, $this->staff, $this->admin] as $user) {
            $view = $this->api('GET', $this->base().'/quy-trinh-buoc-03', [], $user)->assertOk();
            $view->assertJsonPath('data.hoan_thanh', true);
            foreach ($view->json('data.items') as $i => $item) {
                $this->assertStringContainsString($guides[$i], $item['huong_dan_nop']);
                $this->assertTrue($item['thuoc_bo_tem']);
            }
        }
        $this->assertSame(0, DB::table('lich_su_giay_to')->where('su_kien', 'CHON_BO_TEM')->count());
        $this->assertSame([null, null], $this->file->giayToHoSo()->orderBy('id')->pluck('thuoc_bo_tem')->all());
        $this->assertDatabaseCount('loai_giay_to', 2);
        $history = DB::table('lich_su_tien_do_ho_so')->orderBy('id')->get()->toJson();
        $this->approvedFile();
        $this->assertFalse($this->review()['hoan_thanh']);
        $this->stage('XIN_TEM_TIM')->assertUnprocessable();
        $this->assertSame($history, DB::table('lich_su_tien_do_ho_so')->orderBy('id')->get()->toJson());
    }

    public function test_missing_pair_and_legacy_false_flags_never_skip_stamps(): void
    {
        $pair = $this->pair();
        $this->file->giayToHoSo()->update(['thuoc_bo_tem' => false]);
        $this->assertSame([true, true], array_column($this->review()['items'], 'thuoc_bo_tem'));
        $this->stage('XIN_TEM_VANG')->assertUnprocessable();
        $pair[1]->forceFill(['yeu_cau_nop' => false])->save();
        $review = $this->review();
        $this->assertNotSame('NOT_APPLICABLE', $review['buoc']['XIN_TEM_VANG']['trang_thai']);
        $this->assertFalse($review['hoan_thanh']);
        $this->stage('XIN_TEM_VANG')->assertUnprocessable();
        $this->stage('HOAN_THIEN_HO_SO')->assertUnprocessable();
    }

    public function test_explicit_completed_pair_and_history_are_not_rewritten_by_projection(): void
    {
        $this->prepareAcademic();
        foreach (\App\Support\QuyTrinhBuoc03::MANUAL as $code) $this->stage($code)->assertOk();
        $before = [];
        foreach (['giay_to_ho_so', 'lich_su_giay_to', 'tien_do_ho_so', 'lich_su_tien_do_ho_so'] as $table) {
            $before[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        foreach ([$this->student, $this->staff, $this->admin] as $user) {
            $this->api('GET', $this->base().'/quy-trinh-buoc-03', [], $user)->assertOk()->assertJsonPath('data.hoan_thanh', true);
        }
        foreach ($before as $table => $rows) $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson());
    }

    public function test_partial_or_invalid_explicit_legacy_choice_is_not_silently_overridden(): void
    {
        $pair = $this->pair();
        $pair[0]->forceFill(['thuoc_bo_tem' => true])->save();
        $this->assertSame([true, false], array_column($this->review()['items'], 'thuoc_bo_tem'));
        $this->stage('XIN_TEM_VANG')->assertUnprocessable();
        DB::table('loai_giay_to')->insert(['id' => 3, 'ma_loai' => 'CCCD', 'ten_loai' => 'CCCD']);
        $legacy = $this->file->giayToHoSo()->create(['loai_giay_to_id' => 3]);
        $legacy->forceFill(['yeu_cau_nop' => true, 'thuoc_bo_tem' => true])->save();
        $this->assertTrue($this->review()['items'][2]['canh_bao_tem_cu']);
        $this->stage('XIN_TEM_VANG')->assertUnprocessable();
    }

    public function test_guidance_belongs_to_each_default_document_and_never_counts_as_receipt(): void
    {
        $pair = $this->pair();
        $guides = ['Cần bảng điểm Đại học', 'Cần bằng tốt nghiệp Đại học'];
        foreach ($pair as $i => $doc) {
            $this->doc = $doc;
            $this->requestDoc()->assertOk(); $this->approvedFile();
            $this->requestPaper(['huong_dan_nop' => $guides[$i]], $i ? $this->admin : $this->staff)->assertOk();
            $this->assertFalse($this->doc->fresh()->ban_giay_hop_le);
            $this->assertEquals(0, $this->doc->fresh()->so_ban_da_nhan);
            $this->stage('XIN_TEM_VANG', 'PROCESSING')->assertUnprocessable();
        }
        foreach ([$this->student, $this->staff, $this->admin] as $user) {
            $set = $this->api('GET', $this->base().'/quy-trinh-buoc-03', [], $user)->assertOk()->json('data.bo_tem');
            $this->assertSame(['Học bạ THPT', 'Bằng tốt nghiệp THPT'], array_column($set['tai_lieu'], 'ten'));
            $this->assertSame($guides, array_column($set['tai_lieu'], 'huong_dan_nop'));
            $this->assertFalse($set['du_dieu_kien']);
            $this->assertArrayNotHasKey('trinh_do_cao_nhat', $set);
            $this->assertArrayNotHasKey('phien_ban_xac_nhan', $set);
        }
        $this->assertSame(0, DB::table('ghi_chu_ho_so')->count());
        $this->assertSame(0, DB::table('lich_su_giay_to')->where('su_kien', 'CHON_BO_TEM')->count());
        $this->assertSame(['HOC_BA', 'BANG_TOT_NGHIEP'], DB::table('loai_giay_to')->orderBy('id')->pluck('ma_loai')->all());
    }

    public function test_changed_guidance_preserves_receipts_and_requires_revalidation_before_stamps(): void
    {
        $this->prepareAcademic();
        foreach (\App\Support\QuyTrinhBuoc03::MANUAL as $code) $this->stage($code)->assertOk();
        $history = DB::table('lich_su_tien_do_ho_so')->orderBy('id')->get()->toJson();
        $count = $this->doc->lichSu()->count();
        $this->requestPaper(['huong_dan_nop' => 'Cần bảng điểm Đại học'])->assertOk();
        $doc = $this->doc->fresh();
        $this->assertSame(3, $doc->so_ban_da_nhan);
        $this->assertFalse($doc->ban_giay_hop_le);
        $this->assertSame($count + 1, $doc->lichSu()->count());
        $this->assertSame($history, DB::table('lich_su_tien_do_ho_so')->orderBy('id')->get()->toJson());
        $this->assertTrue($this->review()['buoc']['XIN_TEM_VANG']['can_ra_soat_lai']);
        $this->assertTrue($this->review()['buoc']['XIN_TEM_TIM']['can_ra_soat_lai']);
        $this->assertFalse($this->review()['hoan_thanh']);
        $this->stage('XIN_TEM_VANG', 'PROCESSING')->assertUnprocessable();
        $this->stage('XIN_TEM_TIM', 'PROCESSING')->assertUnprocessable();
        $this->receive()->assertOk();
        foreach (['DICH_THUAT', 'CONG_CHUNG'] as $action) $this->edit(['thao_tac' => $action, 'trang_thai' => 'COMPLETED'])->assertOk();
        $this->stage('XIN_TEM_TIM')->assertUnprocessable();
        foreach (\App\Support\QuyTrinhBuoc03::MANUAL as $code) $this->stage($code)->assertOk();
        $this->assertTrue($this->review()['hoan_thanh']);
        $eventCount = $doc->lichSu()->count();
        $this->requestPaper(['huong_dan_nop' => 'Cần bảng điểm Đại học'])->assertOk();
        $this->assertSame($eventCount, $doc->lichSu()->count());
        $this->assertTrue($this->review()['hoan_thanh']);
    }

    public function test_guidance_write_keeps_role_assignment_revision_and_closed_file_guards(): void
    {
        $this->pair(); $this->readyPaper(); $this->receive()->assertOk();
        $this->requestPaper(['huong_dan_nop' => 'Cần bảng điểm Đại học'], $this->student)->assertForbidden();
        $this->requestPaper(['huong_dan_nop' => 'Cần bảng điểm Đại học'], $this->account('STAFF'))->assertNotFound();
        $this->requestPaper(['huong_dan_nop' => 'Cần bảng điểm Đại học', 'phien_ban_cap_nhat' => 0])->assertConflict();
        $this->assertTrue($this->doc->fresh()->ban_giay_hop_le);
        $this->requestPaper(['huong_dan_nop' => 'Cần bảng điểm Đại học'], $this->admin)->assertOk();
        $this->file->update(['trang_thai' => 'DA_DONG']);
        $this->requestPaper(['huong_dan_nop' => 'Cần bản gốc'], $this->admin)->assertConflict();
    }

    public function test_profile_changes_do_not_switch_default_documents_or_invalidate_valid_stamp_evidence(): void
    {
        $this->prepareAcademic();
        foreach (\App\Support\QuyTrinhBuoc03::MANUAL as $code) $this->stage($code)->assertOk();
        $before = $this->review();
        $student = $this->file->hocSinh()->firstOrFail();
        $student->forceFill(['truong_da_tot_nghiep' => 'Trường Đại học kiểm thử', 'nam_tot_nghiep' => 2025,
            'phien_ban_ho_so' => $student->phien_ban_ho_so + 1])->save();
        $this->assertSame(json_encode($before, JSON_THROW_ON_ERROR), json_encode($this->review(), JSON_THROW_ON_ERROR));
        $history = DB::table('lich_su_giay_to')->orderBy('id')->get()->toJson();
        $this->stamp('DAI_HOC')->assertUnprocessable();
        $this->assertSame($history, DB::table('lich_su_giay_to')->orderBy('id')->get()->toJson());
    }

    public function test_missing_entire_pair_or_zero_physical_requirement_cannot_waive_stamps(): void
    {
        $this->choose()->assertOk(); $this->readyPaper(); $this->receive()->assertOk();
        $this->stage('XIN_TEM_VANG', 'PROCESSING')->assertUnprocessable();
        $this->stage('HOAN_THIEN_HO_SO')->assertUnprocessable();
        $this->prepareAcademic();
        $this->doc->forceFill(['so_ban_can_nop' => 0, 'so_ban_da_nhan' => 0, 'ban_giay_hop_le' => true])->save();
        $this->stage('XIN_TEM_VANG', 'PROCESSING')->assertUnprocessable();
        $this->assertContains('Cần xác nhận số bản giấy lớn hơn 0 để xin tem.', $this->review()['bo_tem']['tai_lieu'][0]['thieu']);
    }
}
