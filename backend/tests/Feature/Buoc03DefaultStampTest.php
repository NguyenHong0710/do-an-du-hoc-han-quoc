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
}
