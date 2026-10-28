<?php

namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\LichSuDangKyTruong;
use App\Models\NguoiDung;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\DangKyTruongTestCase;
use Tests\Support\GiayToSqliteSchema;
use Tests\Support\NopTruongSqliteSchema;
use Tests\Support\TruongSqliteSchema;

class GhiNhanDangKyTruongTest extends DangKyTruongTestCase
{
    protected bool $submissionSchema = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Isolate legacy submission contracts; Buoc02Test covers the real approval/capacity gate.
        $this->mock(\App\Support\DieuKienNopBuoc02::class, fn ($m) => $m->shouldReceive('check')->andReturnNull());
        // Keep these tests focused on manual registration/history contracts.
        // Buoc03Test verifies all submission APIs with the real prerequisite.
        $this->mock(\App\Support\DieuKienNopSauBuoc03::class, function ($mock) {
            $mock->shouldReceive('completed')->andReturn(true);
            $mock->shouldReceive('check')->andReturnNull();
        });
        $this->travelTo(now()->setDate(2026, 10, 12)->setTime(12, 0));
        (require database_path('migrations/2026_09_18_000010_create_loai_giay_to_table.php'))->up();
        GiayToSqliteSchema::create(true);
        NopTruongSqliteSchema::create();
        TruongSqliteSchema::createCheckedTable('giai_doan_ho_so', '2026_09_18_000011_create_giai_doan_ho_so_table.php');
        TruongSqliteSchema::createCheckedTable('tien_do_ho_so', '2026_09_18_000013_create_tien_do_ho_so_table.php');
        DB::table('giai_doan_ho_so')->insert(['id' => 1, 'ma_giai_doan' => 'PHONG_VAN_TRUONG', 'ten_giai_doan' => 'Phỏng vấn trường', 'thu_tu' => 5, 'cach_xac_dinh' => 'THU_CONG']);
        $this->file->tienDoHoSo()->create(['giai_doan_ho_so_id' => 1, 'trang_thai' => 'NOT_STARTED']);
    }

    private function registration(int $program = 1): DangKyTruong
    {
        return DangKyTruong::findOrFail($this->create($program)->assertCreated()->json('data.id'));
    }

    private function payload(DangKyTruong $row, string $target = 'DA_NOP'): array
    {
        $row->refresh();

        return ['trang_thai_hien_tai' => $row->trang_thai, 'trang_thai' => $target,
            'phien_ban_cap_nhat' => $row->lichSu()->max('id'),
            ...($row->trang_thai === 'CHUAN_BI' ? ['ngay_nop' => '2026-10-09T10:00:00+07:00'] : []),
            ...($target === 'CHO_PHONG_VAN' ? ['ngay_phong_van' => '2026-10-10T10:00:00+07:00'] : []),
            ...(in_array($target, ['DAU', 'TRUOT']) ? ['ngay_ket_qua' => '2026-10-11T10:00:00+07:00', 'noi_dung_ket_qua' => 'Kết quả dành cho học sinh'] : [])];
    }

    private function record(DangKyTruong $row, array $data, ?NguoiDung $user = null)
    {
        return $this->api('PATCH', $this->path().'/'.$row->id.'/ghi-nhan', $data, $user ?? $this->staff);
    }

    private function untouched(): array
    {
        $out = [];
        foreach (['tien_do_ho_so', 'giay_to_ho_so', 'phien_ban_giay_to', 'lich_su_giay_to', 'yeu_cau_giay_to_truong', 'lich_su_yeu_cau_giay_to', 'lan_nop_ho_so_truong', 'chi_tiet_lan_nop_truong', 'ho_so_du_hoc', 'lich_su_chon_truong'] as $table) {
            $out[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        return $out;
    }

    public function test_create_without_checklist_preserves_unique_and_no_side_effects(): void
    {
        $before = $this->untouched();
        $row = $this->registration();
        $this->assertSame('CHUAN_BI', $row->trang_thai);
        $this->assertNull($row->ngay_nop);
        $this->create()->assertConflict();
        $this->assertSame($before, $this->untouched());
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
    }

    public function test_real_submission_and_result_are_atomic_without_c3_or_timeline_writes(): void
    {
        $row = $this->registration();
        $before = $this->untouched();
        $this->record($row, $this->payload($row, 'DAU'))->assertOk()->assertJsonPath('data.trang_thai', 'DAU');
        $row->refresh();
        $this->assertSame('2026-10-09 03:00:00', $row->ngay_nop->format('Y-m-d H:i:s'));
        $this->assertTrue($row->ngay_nop->lt($row->created_at));
        $this->assertNull($row->ngay_phong_van);
        $this->assertNull($row->chot_giay_to_luc);
        $this->assertNull($row->nguoi_chot_giay_to_id);
        $this->assertSame(['TAO', 'GHI_NHAN_NOP_THU_CONG', 'CAP_NHAT_KET_QUA'], $row->lichSu()->orderBy('id')->pluck('su_kien')->all());
        $event = $row->lichSu()->where('su_kien', 'GHI_NHAN_NOP_THU_CONG')->firstOrFail();
        $this->assertTrue($event->ngay_nop_thuc_te->equalTo($row->ngay_nop));
        $this->assertNull($event->lan_nop_id);
        $this->assertSame($this->staff->id, $event->nguoi_thuc_hien_id);
        $this->assertSame($before, $this->untouched());
    }

    public function test_missing_unknown_or_future_submission_is_never_invented(): void
    {
        $row = $this->registration();
        foreach (['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT'] as $target) {
            $payload = $this->payload($row, $target);
            unset($payload['ngay_nop']);
            $this->record($row, $payload)->assertUnprocessable()->assertJsonValidationErrors('ngay_nop');
            foreach ([null, '', 'không biết', '2026-10-13T10:00:00+00:00'] as $value) {
                $this->record($row, [...$payload, 'ngay_nop' => $value])->assertUnprocessable();
            }
        }
        $this->assertNull($row->fresh()->ngay_nop);
        $this->assertSame('CHUAN_BI', $row->fresh()->trang_thai);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
    }

    public function test_submission_only_then_b2_interview_and_result_still_work(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row))->assertOk();
        $b2 = $this->payload($row, 'CHO_PHONG_VAN');
        unset($b2['phien_ban_cap_nhat']);
        $this->api('PATCH', $this->path().'/'.$row->id.'/ket-qua', $b2, $this->staff)->assertOk();
        $this->record($row, $this->payload($row, 'TRUOT'))->assertOk();
        $this->assertNotNull($row->fresh()->ngay_phong_van);
        $this->assertSame('TRUOT', $row->fresh()->trang_thai);
    }

    public function test_combined_interview_and_pass_fail_without_interview(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row, 'CHO_PHONG_VAN'))->assertOk();
        $this->record($row, $this->payload($row, 'DAU'))->assertOk();
        $other = $this->registration(2);
        $this->record($other, $this->payload($other, 'TRUOT'))->assertOk();
        $this->assertNull($other->fresh()->ngay_phong_van);
    }

    public function test_invalid_b2_dates_or_content_roll_back_manual_submission_too(): void
    {
        $row = $this->registration();
        foreach ([['ngay_ket_qua' => '2026-10-08T10:00:00+07:00'], ['ngay_ket_qua' => '2026-10-13T10:00:00+07:00'], ['noi_dung_ket_qua' => '   ']] as $override) {
            $this->record($row, array_replace($this->payload($row, 'DAU'), $override))->assertUnprocessable();
            $this->assertNull($row->fresh()->ngay_nop);
            $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
        }
        $this->record($row, array_replace($this->payload($row, 'CHO_PHONG_VAN'), ['ngay_phong_van' => '2026-10-08T10:00:00+07:00']))->assertUnprocessable();
        $this->assertSame('CHUAN_BI', $row->fresh()->trang_thai);
    }

    public function test_result_cannot_precede_interview_and_existing_interview_cannot_be_overwritten(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row, 'CHO_PHONG_VAN'))->assertOk();
        $before = $row->fresh()->getAttributes();
        $this->record($row, array_replace($this->payload($row, 'DAU'), ['ngay_ket_qua' => '2026-10-09T11:00:00+07:00']))->assertUnprocessable();
        $this->record($row, $this->payload($row, 'CHO_PHONG_VAN'))->assertConflict();
        $this->assertSame($before, $row->fresh()->getAttributes());
    }

    public function test_replay_stale_state_and_stale_history_cannot_duplicate_events(): void
    {
        $row = $this->registration();
        $stale = $this->payload($row);
        $this->record($row, $stale)->assertOk();
        $this->record($row, $stale)->assertConflict();
        $current = $this->payload($row, 'DAU');
        $this->record($row, [...$current, 'phien_ban_cap_nhat' => $stale['phien_ban_cap_nhat']])->assertConflict();
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
        $this->record($row, $current)->assertOk();
        $this->record($row, [...$current, 'trang_thai' => 'TRUOT'])->assertConflict();
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 3);
        $this->assertSame('DAU', $row->fresh()->trang_thai);
    }

    public function test_submission_date_and_server_owned_fields_cannot_be_rewritten(): void
    {
        $row = $this->registration();
        foreach (['lan_nop_id' => 1, 'chot_giay_to_luc' => now()->toISOString(), 'nguoi_cap_nhat_id' => $this->admin->id, 'ghi_chu' => 'override', 'snapshot' => []] as $key => $value) {
            $this->record($row, [...$this->payload($row), $key => $value])->assertUnprocessable();
        }
        $this->record($row, $this->payload($row))->assertOk();
        $this->record($row, [...$this->payload($row, 'DAU'), 'ngay_nop' => '2026-10-08T10:00:00+07:00'])->assertUnprocessable();
        $this->record($row, $this->payload($row))->assertConflict();
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
    }

    public function test_permissions_assignment_and_dossier_lifecycle(): void
    {
        $row = $this->registration();
        $payload = $this->payload($row);
        $this->record($row, $payload, $this->student)->assertForbidden();
        $this->record($row, $payload, $this->account('STAFF'))->assertNotFound();
        $this->api('PATCH', $this->path().'/'.$row->id.'/ghi-nhan', $payload)->assertUnauthorized();
        $this->api('PATCH', $this->path($this->otherFile).'/'.$row->id.'/ghi-nhan', $payload, $this->admin)->assertNotFound();
        $this->file->update(['nhan_vien_id' => null]);
        $this->record($row, $payload)->assertNotFound();
        $this->file->update(['trang_thai' => 'TAM_DUNG']);
        $this->record($row, $payload, $this->admin)->assertConflict();
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
    }

    public function test_history_failure_rolls_back_both_submission_and_result(): void
    {
        $row = $this->registration();
        $payload = $this->payload($row, 'DAU');
        LichSuDangKyTruong::creating(function ($event) {
            if ($event->su_kien === 'CAP_NHAT_KET_QUA') {
                throw new RuntimeException('Simulated history failure');
            }
        });
        try {
            $this->record($row, $payload)->assertStatus(500);
            $this->assertSame('CHUAN_BI', $row->fresh()->trang_thai);
            $this->assertNull($row->fresh()->ngay_nop);
            $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
        } finally {
            LichSuDangKyTruong::flushEventListeners();
        }
    }

    public function test_passed_result_and_official_selection_are_preserved(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row, 'DAU'))->assertOk();
        $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', ['dang_ky_truong_id' => $row->id, 'phien_ban_lua_chon' => 0, 'chuong_trinh_hien_tai_id' => null], $this->staff)->assertForbidden();
        $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', ['dang_ky_truong_id' => $row->id, 'phien_ban_lua_chon' => 0, 'chuong_trinh_hien_tai_id' => null], $this->admin)->assertOk();
        $before = $row->fresh()->getAttributes();
        $unchanged = $this->untouched();
        $this->record($row, $this->payload($row, 'TRUOT'))->assertUnprocessable();
        $other = $this->registration(2);
        $this->record($other, $this->payload($other, 'TRUOT'))->assertOk();
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame($unchanged, $this->untouched());
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc?kem_lich_su=0', [], $this->staff)->assertOk()->assertJsonPath('data.items', [])->assertJsonPath('data.dang_ky_chinh_thuc_id', $row->id);
        $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->staff)->assertOk()->assertJsonCount(1, 'data.items');
    }

    public function test_student_history_shows_actual_date_without_internal_data(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row))->assertOk();
        $response = $this->api('GET', $this->path().'/'.$row->id.'/lich-su', [], $this->student)->assertOk();
        $response->assertJsonPath('data.items.0.su_kien', 'GHI_NHAN_NOP_THU_CONG')->assertJsonPath('data.items.0.ngay_nop_thuc_te', '2026-10-09T03:00:00.000000Z');
        $this->assertArrayNotHasKey('nguoi_thuc_hien_id', $response->json('data.items.0'));
        $this->assertArrayNotHasKey('ly_do', $response->json('data.items.0'));
    }

    public function test_c3_cannot_treat_manual_submission_as_snapshot_evidence(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row))->assertOk();
        $this->api('GET', $this->path().'/'.$row->id.'/lan-nop/ra-soat', [], $this->staff)->assertOk()->assertJsonPath('data.du_dieu_kien', false);
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 0);
    }

    public function test_migration_down_refuses_manual_history(): void
    {
        $row = $this->registration();
        $this->record($row, $this->payload($row))->assertOk();
        $this->expectException(RuntimeException::class);
        (require database_path('migrations/2026_10_12_000001_add_manual_registration_history.php'))->down();
    }

    public function test_check_rejects_manual_event_without_date_or_with_c3_fields(): void
    {
        $row = $this->registration();
        $base = ['dang_ky_truong_id' => $row->id, 'su_kien' => 'GHI_NHAN_NOP_THU_CONG', 'trang_thai_truoc' => 'CHUAN_BI', 'trang_thai_sau' => 'DA_NOP', 'nguoi_thuc_hien_id' => $this->staff->id];
        foreach ([[], ['ngay_nop_thuc_te' => '2026-10-09 03:00:00', 'phan_hoi' => 'CHAP_NHAN'], ['ngay_nop_thuc_te' => '2026-10-09 03:00:00', 'trang_thai_truoc' => null], ['ngay_nop_thuc_te' => '2026-10-09 03:00:00', 'trang_thai_sau' => 'DAU']] as $extra) {
            try {
                DB::table('lich_su_dang_ky_truong')->insert(array_replace($base, $extra));
                $this->fail('CHECK must reject invalid manual history');
            } catch (QueryException $e) {
                $this->assertStringContainsString('CHECK constraint failed', $e->getMessage());
            }
        }
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
    }
}
