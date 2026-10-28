<?php

namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\HoSoDuHoc;
use App\Models\LichSuChonTruong;
use App\Models\LichSuDangKyTruong;
use App\Models\NguoiDung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\DangKyTruongTestCase;

class KetQuaDangKyTruongTest extends DangKyTruongTestCase
{
    // Fixtures exist only in the guarded SQLite :memory: connection. There is no submission API in B2.
    private function submitted(int $program = 1, ?HoSoDuHoc $file = null): DangKyTruong
    {
        $id = $this->create($program, $this->admin, $file)->assertCreated()->json('data.id');
        $row = DangKyTruong::findOrFail($id);
        $row->update(['trang_thai' => 'DA_NOP', 'ngay_nop' => now()->subDays(4),
            'chot_giay_to_luc' => now()->subDays(4), 'nguoi_chot_giay_to_id' => $this->admin->id]);

        return $row;
    }

    private function recordResult(DangKyTruong $row, string $target = 'DAU', ?NguoiDung $user = null, array $override = []): TestResponse
    {
        $payload = ['trang_thai_hien_tai' => $row->trang_thai, 'trang_thai' => $target,
            ...($target === 'CHO_PHONG_VAN' ? ['ngay_phong_van' => now()->subDays(2)->format('Y-m-d\TH:i:sP')]
                : ['ngay_ket_qua' => now()->subDay()->format('Y-m-d\TH:i:sP'), 'noi_dung_ket_qua' => 'Kết quả dành cho học sinh'])];

        return $this->api('PATCH', $this->path().'/'.$row->id.'/ket-qua', array_replace($payload, $override), $user ?? $this->admin);
    }

    private function selection(): array
    {
        return $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->admin)->assertOk()->json('data');
    }

    private function choose(?int $id, ?array $snapshot = null, ?string $reason = null, ?NguoiDung $user = null): TestResponse
    {
        $snapshot ??= $this->selection();

        return $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', ['dang_ky_truong_id' => $id,
            'phien_ban_lua_chon' => $snapshot['phien_ban_lua_chon'],
            'chuong_trinh_hien_tai_id' => $snapshot['chuong_trinh_hien_tai_id'], 'ly_do' => $reason], $user ?? $this->admin);
    }

    private function passed(int $program = 1): DangKyTruong
    {
        $row = $this->submitted($program);
        $this->recordResult($row)->assertOk();

        return $row->fresh();
    }

    public function test_preparing_cannot_jump_to_result_interview_or_submitted(): void
    {
        $row = DangKyTruong::findOrFail($this->create()->assertCreated()->json('data.id'));
        foreach (['DAU', 'TRUOT', 'CHO_PHONG_VAN'] as $target) {
            $this->recordResult($row, $target)->assertUnprocessable();
            $this->recordResult($row, $target, override: ['trang_thai_hien_tai' => 'DA_NOP'])->assertConflict();
        }
        $this->recordResult($row, 'DA_NOP', override: ['trang_thai_hien_tai' => 'DA_NOP'])->assertUnprocessable();
        $this->assertSame('CHUAN_BI', $row->fresh()->trang_thai);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
        $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
    }

    public function test_submitted_can_pass_or_fail_without_interview_and_continue_same_file(): void
    {
        foreach ([1 => 'TRUOT', 2 => 'DAU'] as $program => $target) {
            $row = $this->submitted($program);
            $this->recordResult($row, $target, $this->staff)->assertOk()->assertJsonPath('data.trang_thai', $target)
                ->assertJsonPath('data.ngay_phong_van', null)->assertJsonPath('data.noi_dung_ket_qua', 'Kết quả dành cho học sinh');
            $this->assertDatabaseHas('lich_su_dang_ky_truong', ['dang_ky_truong_id' => $row->id, 'su_kien' => 'CAP_NHAT_KET_QUA',
                'trang_thai_truoc' => 'DA_NOP', 'trang_thai_sau' => $target, 'nguoi_thuc_hien_id' => $this->staff->id]);
        }
        $this->assertDatabaseCount('ho_so_du_hoc', 2);
        $this->assertDatabaseCount('dang_ky_truong', 2);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 4);
        $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
    }

    public function test_interview_then_result_preserves_snapshots_and_actor_time(): void
    {
        foreach ([1 => 'DAU', 2 => 'TRUOT'] as $program => $target) {
            $row = $this->submitted($program);
            $this->recordResult($row, 'CHO_PHONG_VAN', $this->staff)->assertOk();
            $interview = $row->lichSu()->where('su_kien', 'CAP_NHAT_KET_QUA')->firstOrFail()->getAttributes();
            $this->recordResult($row->fresh(), $target)->assertOk();
            $this->assertSame($interview, $row->lichSu()->findOrFail($interview['id'])->getAttributes());
            $final = $row->lichSu()->orderByDesc('id')->firstOrFail();
            $this->assertSame('CHO_PHONG_VAN', $final->trang_thai_truoc);
            $this->assertSame($this->admin->id, $final->nguoi_thuc_hien_id);
            $this->assertNotNull($final->created_at);
            $this->assertTrue($final->ngay_phong_van->equalTo($row->fresh()->ngay_phong_van));
            $this->assertTrue($final->ngay_ket_qua->equalTo($row->fresh()->ngay_ket_qua));
        }
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 6);
    }

    public function test_final_results_cannot_be_overwritten_or_retried(): void
    {
        foreach ([1 => 'DAU', 2 => 'TRUOT'] as $program => $target) {
            $row = $this->submitted($program);
            $this->recordResult($row, $target)->assertOk();
            $before = $row->fresh()->getAttributes();
            foreach (['DAU', 'TRUOT', 'CHO_PHONG_VAN'] as $next) {
                $this->recordResult($row, $next)->assertConflict();
            }
            $this->assertSame($before, $row->fresh()->getAttributes());
        }
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 4);
    }

    public function test_dates_payload_allowlist_and_nonempty_result_are_enforced(): void
    {
        $row = $this->submitted();
        foreach ([['ngay_ket_qua' => now()->addDay()->format('Y-m-d\TH:i:sP')],
            ['ngay_ket_qua' => now()->subDays(5)->format('Y-m-d\TH:i:sP')], ['ngay_ket_qua' => '2026-10-09'],
            ['ngay_ket_qua' => null], ['noi_dung_ket_qua' => '   '], ['noi_dung_ket_qua' => str_repeat('a', 4001)],
            ['ngay_nop' => null], ['ghi_chu' => 'internal'], ['chuong_trinh_truong_id' => 2], ['nguoi_cap_nhat_id' => 999]] as $override) {
            $this->recordResult($row, override: $override)->assertUnprocessable();
        }
        $this->recordResult($row, 'DA_NOP')->assertUnprocessable();
        $this->recordResult($row, 'CHO_PHONG_VAN', override: ['ngay_phong_van' => null])->assertUnprocessable();
        $this->recordResult($row, 'CHO_PHONG_VAN', override: ['ngay_phong_van' => now()->subDays(5)->format('Y-m-d\TH:i:sP')])->assertUnprocessable();
        $this->recordResult($row, 'CHO_PHONG_VAN', override: ['ngay_phong_van' => '2026-10-09'])->assertUnprocessable();
        $this->recordResult($row, 'CHO_PHONG_VAN')->assertOk();
        $this->recordResult($row->fresh(), override: ['ngay_ket_qua' => now()->subDays(3)->format('Y-m-d\TH:i:sP')])->assertUnprocessable();
        $this->recordResult($row->fresh(), 'CHO_PHONG_VAN')->assertConflict();
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
    }

    public function test_inconsistent_existing_data_is_not_silently_repaired(): void
    {
        $row = $this->submitted();
        $row->update(['noi_dung_ket_qua' => 'Kết quả cũ cần rà soát']);
        $this->recordResult($row)->assertConflict();
        $this->assertSame('Kết quả cũ cần rà soát', $row->fresh()->noi_dung_ket_qua);
        $row->update(['noi_dung_ket_qua' => null, 'ngay_nop' => now()->addDay()]);
        $this->recordResult($row)->assertConflict();
        $row->update(['ngay_nop' => now()->subDays(4), 'trang_thai' => 'CHO_PHONG_VAN']);
        $this->recordResult($row)->assertUnprocessable();
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
    }

    public function test_result_and_selection_scopes_recheck_assignment_and_file_status(): void
    {
        $row = $this->submitted();
        $other = $this->submitted(1, $this->otherFile);
        $this->recordResult($row, user: $this->student)->assertForbidden();
        $this->recordResult($other)->assertNotFound();
        $this->api('PATCH', $this->path($this->otherFile).'/'.$other->id.'/ket-qua', [], $this->staff)->assertNotFound();
        foreach ([$this->staff, $this->student] as $user) {
            $this->api('GET', $this->path($this->otherFile).'/lua-chon-chinh-thuc', [], $user)->assertNotFound();
        }
        $this->file->update(['nhan_vien_id' => null]);
        $this->recordResult($row, user: $this->staff)->assertNotFound();
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->staff)->assertNotFound();
        $this->file->update(['nhan_vien_id' => $this->staff->nhanVien->id]);
        $this->staff->nhanVien()->update(['trang_thai' => 'NGHI_LAM']);
        $this->recordResult($row, user: $this->staff)->assertNotFound();
        $this->staff->nhanVien()->update(['trang_thai' => 'DANG_LAM']);
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $status) {
            $this->file->update(['trang_thai' => $status]);
            $this->recordResult($row, user: $this->staff)->assertNotFound();
            $this->recordResult($row)->assertConflict();
            $this->choose($row->id)->assertConflict();
            $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->student)->assertOk();
        }
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc')->assertUnauthorized();
        $this->api('PATCH', $this->path().'/'.$row->id.'/ket-qua')->assertUnauthorized();
        $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc')->assertUnauthorized();
    }

    public function test_only_admin_selects_and_part_a_cannot_write_official_program(): void
    {
        $row = $this->passed();
        foreach ([$this->staff, $this->student] as $user) {
            $this->choose($row->id, user: $user)->assertForbidden();
            $this->api('PUT', '/ho-so-du-hoc/'.$this->file->id, ['chuong_trinh_truong_id' => 1], $user)->assertForbidden();
        }
        $this->api('PUT', '/ho-so-du-hoc/'.$this->file->id, ['chuong_trinh_truong_id' => 1], $this->admin)->assertUnprocessable();
        $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
        $this->choose($row->id)->assertOk()->assertJsonPath('data.dang_ky_chinh_thuc_id', $row->id);
        $this->assertSame(1, $this->file->fresh()->chuong_trinh_truong_id);
    }

    public function test_cannot_select_unaccepted_or_foreign_registration(): void
    {
        $row = DangKyTruong::findOrFail($this->create()->assertCreated()->json('data.id'));
        $this->choose($row->id)->assertUnprocessable();
        $row->update(['trang_thai' => 'DA_NOP', 'ngay_nop' => now()->subDays(4)]);
        $this->choose($row->id)->assertUnprocessable();
        $this->recordResult($row, 'CHO_PHONG_VAN')->assertOk();
        $this->choose($row->id)->assertUnprocessable();
        $this->recordResult($row->fresh(), 'TRUOT')->assertOk();
        $this->choose($row->id)->assertUnprocessable();
        $other = $this->submitted(1, $this->otherFile);
        $other->update(['trang_thai' => 'DAU', 'ngay_ket_qua' => now()->subDay()]);
        $this->choose($other->id)->assertNotFound();
        $this->choose(999)->assertNotFound();
        $this->assertDatabaseCount('lich_su_chon_truong', 0);
    }

    public function test_passed_legacy_choice_requires_valid_submission_and_result_dates(): void
    {
        $row = $this->passed();
        $valid = $row->only(['ngay_nop', 'ngay_ket_qua']);
        foreach ([['ngay_nop' => null], ['ngay_ket_qua' => null],
            ['ngay_ket_qua' => $row->ngay_nop->copy()->subSecond()],
            ['ngay_ket_qua' => now()->addDay()]] as $invalid) {
            // Simulate historical rows from before CHECK constraints, only in this memory DB.
            $this->assertSame('sqlite', DB::connection()->getDriverName());
            $this->assertSame(':memory:', DB::connection()->getDatabaseName());
            DB::statement('PRAGMA ignore_check_constraints = ON');
            try {
                $row->forceFill([...$valid, ...$invalid])->save();
            } finally {
                DB::statement('PRAGMA ignore_check_constraints = OFF');
            }
            $before = $row->fresh()->getAttributes();
            $this->choose($row->id)->assertUnprocessable()->assertJsonValidationErrors('dang_ky_truong_id');
            $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
            $this->assertDatabaseCount('lich_su_chon_truong', 0);
            $this->assertSame($before, $row->fresh()->getAttributes());
        }
        $row->forceFill($valid)->save();
        $this->choose($row->id)->assertOk()->assertJsonPath('data.dang_ky_chinh_thuc_id', $row->id);
    }

    public function test_choice_change_clear_preserve_registrations_and_full_history(): void
    {
        $a = $this->passed();
        $b = $this->passed(2);
        $before = DangKyTruong::orderBy('id')->get()->toArray();
        $this->choose($a->id)->assertOk();
        $this->choose($a->id)->assertConflict();
        foreach ([null, '', '   '] as $reason) {
            $this->choose($b->id, reason: $reason)->assertUnprocessable()->assertJsonValidationErrors('ly_do');
        }
        $this->choose($b->id, reason: '  Phù hợp nguyện vọng  ')->assertOk();
        $this->choose(null)->assertUnprocessable();
        $this->choose(null, reason: 'Cần xem xét thêm')->assertOk()->assertJsonPath('data.dang_ky_chinh_thuc_id', null);
        $this->choose($a->id)->assertOk();
        $this->assertSame($before, DangKyTruong::orderBy('id')->get()->toArray());
        $history = LichSuChonTruong::orderBy('id')->get();
        $this->assertSame(['CHON', 'DOI', 'BO', 'CHON'], $history->pluck('su_kien')->all());
        $this->assertSame([null, 1, 2, null], $history->pluck('chuong_trinh_truoc_id')->all());
        $this->assertSame([1, 2, null, 1], $history->pluck('chuong_trinh_sau_id')->all());
        $this->assertSame('Phù hợp nguyện vọng', $history[1]->ly_do);
        foreach ($history as $event) {
            $this->assertSame($this->admin->id, $event->nguoi_thuc_hien_id);
            $this->assertNotNull($event->created_at);
        }
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc?per_page=1&page=2', [], $this->admin)->assertOk()
            ->assertJsonPath('data.pagination.total', 4)->assertJsonCount(1, 'data.items');
    }

    public function test_stale_admin_cannot_overwrite_even_after_a_b_a_or_clear(): void
    {
        $a = $this->passed();
        $b = $this->passed(2);
        $admin2 = $this->account('ADMIN');
        $empty = $this->selection();
        $this->choose($a->id)->assertOk();
        $versionA = $this->selection();
        $this->choose($b->id, $empty, 'Stale', $admin2)->assertConflict();
        $this->choose($b->id, reason: 'Đổi B', user: $admin2)->assertOk();
        $this->choose($a->id, reason: 'Về A')->assertOk();
        $this->choose($b->id, $versionA, 'Stale A', $admin2)->assertConflict();
        $this->choose(null, reason: 'Bỏ A')->assertOk();
        $this->choose($b->id, $empty, user: $admin2)->assertConflict();
        $this->assertDatabaseCount('lich_su_chon_truong', 4);
        $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
    }

    public function test_selection_requires_complete_concurrency_token_and_rejects_extra_fields(): void
    {
        $a = $this->passed();
        $base = ['dang_ky_truong_id' => $a->id, 'phien_ban_lua_chon' => 0, 'chuong_trinh_hien_tai_id' => null];
        foreach (array_keys($base) as $field) {
            $data = $base;
            unset($data[$field]);
            $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', $data, $this->admin)->assertUnprocessable();
        }
        $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', [...$base, 'chuong_trinh_truong_id' => 1], $this->admin)->assertUnprocessable();
        $this->choose($a->id, ['phien_ban_lua_chon' => 0, 'chuong_trinh_hien_tai_id' => 2])->assertConflict();
        $this->assertDatabaseCount('lich_su_chon_truong', 0);
    }

    public function test_legacy_pointer_is_not_acceptance_and_requires_explicit_review(): void
    {
        $this->file->update(['chuong_trinh_truong_id' => 1]);
        $legacy = $this->selection();
        $this->assertTrue($legacy['can_ra_soat_lien_ket_cu']);
        $this->assertNull($legacy['dang_ky_chinh_thuc_id']);
        $this->assertSame(0, $legacy['phien_ban_lua_chon']);
        $this->assertDatabaseCount('dang_ky_truong', 0);
        $row = $this->passed();
        $this->choose($row->id)->assertUnprocessable();
        $this->choose($row->id, reason: 'Đã kiểm tra liên kết cũ và kết quả')->assertOk()
            ->assertJsonPath('data.can_ra_soat_lien_ket_cu', false)->assertJsonPath('data.dang_ky_chinh_thuc_id', $row->id);
        $this->assertDatabaseHas('lich_su_chon_truong', ['su_kien' => 'CHON', 'chuong_trinh_truoc_id' => 1, 'chuong_trinh_sau_id' => 1]);
    }

    public function test_official_and_legacy_linked_registration_cannot_be_withdrawn(): void
    {
        $row = $this->passed();
        $this->choose($row->id)->assertOk();
        $this->api('PATCH', $this->path().'/'.$row->id.'/rut', ['ly_do' => 'Rút chính thức'], $this->admin)->assertConflict();
        $preparing = $this->create(2)->assertCreated()->json('data.id');
        $this->file->update(['chuong_trinh_truong_id' => 2]);
        $this->api('PATCH', $this->path().'/'.$preparing.'/rut', ['ly_do' => 'Rút liên kết cũ'], $this->staff)->assertConflict();
        $this->assertSame('CHUAN_BI', DangKyTruong::findOrFail($preparing)->trang_thai);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 3);
    }

    public function test_student_sees_results_and_choice_without_internal_notes(): void
    {
        $row = $this->passed();
        $this->choose($row->id, reason: 'Bí mật lựa chọn')->assertOk();
        foreach ([$this->path(), $this->path().'/'.$row->id, $this->path().'/'.$row->id.'/lich-su', $this->path().'/lua-chon-chinh-thuc'] as $path) {
            $response = $this->api('GET', $path, [], $this->student)->assertOk();
            $this->assertStringNotContainsString('Bí mật', $response->getContent());
            $this->assertDoesNotMatchRegularExpression('/"(?:ghi_chu|ly_do|ly_do_rut|nguoi_thuc_hien_id|nguoi_tao_id|nguoi_cap_nhat_id)"\s*:/', $response->getContent());
        }
        $this->api('GET', $this->path().'/'.$row->id, [], $this->student)->assertJsonPath('data.noi_dung_ket_qua', 'Kết quả dành cho học sinh');
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->student)->assertJsonPath('data.dang_ky_chinh_thuc_id', $row->id);
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->staff)->assertJsonPath('data.items.0.ly_do', 'Bí mật lựa chọn');
    }

    public function test_history_failures_roll_back_results_and_choices(): void
    {
        $row = $this->submitted();
        foreach (['result', 'choice'] as $operation) {
            if ($operation === 'choice') {
                $this->recordResult($row)->assertOk();
            }
            $model = $operation === 'result' ? LichSuDangKyTruong::class : LichSuChonTruong::class;
            $before = $row->fresh()->getAttributes();
            $count = $model::count();
            $model::created(fn () => throw new RuntimeException('History failed'));
            $this->withoutExceptionHandling();
            try {
                $operation === 'result' ? $this->recordResult($row) : $this->choose($row->id);
                $this->fail('Expected transaction rollback');
            } catch (RuntimeException $exception) {
                $this->assertSame('History failed', $exception->getMessage());
            } finally {
                $model::flushEventListeners();
                $this->withExceptionHandling();
            }
            $this->assertSame($count, $model::count());
            $this->assertSame($before, $row->fresh()->getAttributes());
            $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
        }
    }

    public function test_checks_and_rollback_guards_preserve_b2_history(): void
    {
        $row = $this->passed();
        $this->choose($row->id)->assertOk();
        foreach (['2026_10_09_000003_expand_lich_su_dang_ky_truong_b2.php', '2026_10_09_000004_create_lich_su_chon_truong_table.php'] as $migration) {
            try {
                (require database_path('migrations/'.$migration))->down();
                $this->fail('Expected rollback protection');
            } catch (RuntimeException $exception) {
                $this->assertStringContainsString('rollback', $exception->getMessage());
            }
        }
        foreach ([fn () => DB::table('lich_su_dang_ky_truong')->where('su_kien', 'CAP_NHAT_KET_QUA')->update(['trang_thai_truoc' => 'CHUAN_BI']),
            fn () => DB::table('lich_su_chon_truong')->update(['su_kien' => 'DOI']),
            fn () => DB::table('lich_su_chon_truong')->update(['dang_ky_truong_id' => 999]),
            fn () => DB::table('lich_su_chon_truong')->update(['su_kien' => 'BO', 'dang_ky_truong_id' => null, 'chuong_trinh_sau_id' => null])] as $write) {
            try {
                $write();
                $this->fail('Expected CHECK/FK failure');
            } catch (QueryException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
        $this->assertDatabaseCount('lich_su_chon_truong', 1);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
    }
}
