<?php

namespace Tests\Feature;

use App\Models\GiaiDoanHoSo;
use App\Models\LichSuTienDoHoSo;
use App\Models\NguoiDung;
use App\Models\TienDoHoSo;
use App\Support\KhoiTaoHoSoDuHoc;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Support\DangKyTruongTestCase;
use Tests\Support\GiayToSqliteSchema;
use Tests\Support\TienDoT2SqliteSchema;
use Tests\Support\TruongSqliteSchema;

class CapNhatTienDoHoSoTest extends DangKyTruongTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->freezeTime();
        (require database_path('migrations/2026_09_18_000010_create_loai_giay_to_table.php'))->up();
        GiayToSqliteSchema::create();
        TruongSqliteSchema::createCheckedTable('ghi_chu_ho_so', '2026_09_18_000014_create_ghi_chu_ho_so_table.php');
        foreach (['000011' => 'giai_doan_ho_so', '000013' => 'tien_do_ho_so'] as $number => $table) {
            TruongSqliteSchema::createCheckedTable($table, '2026_09_18_'.$number.'_create_'.$table.'_table.php');
        }
        foreach ([...KhoiTaoHoSoDuHoc::CHINH, ...KhoiTaoHoSoDuHoc::CON] as $i => $code) {
            $stage = GiaiDoanHoSo::forceCreate(['id' => 100 + $i, 'ma_giai_doan' => $code, 'ten_giai_doan' => $code,
                'thu_tu' => $i < 13 ? $i + 1 : $i - 12, 'giai_doan_cha_id' => $i >= 13 ? 102 : null,
                'cach_xac_dinh' => $i === 2 ? 'TU_BUOC_CON' : ($i === 13 ? 'TU_GIAY_TO' : 'THU_CONG')]);
            foreach ([$this->file, $this->otherFile] as $file) {
                $file->tienDoHoSo()->create(['giai_doan_ho_so_id' => $stage->id, 'trang_thai' => in_array($i, [2, 13]) ? null : 'NOT_STARTED']);
            }
        }
        TienDoT2SqliteSchema::create();
    }

    private function row(int $index = 0): TienDoHoSo
    {
        return $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', 100 + $index)->firstOrFail();
    }

    private function url(?TienDoHoSo $row = null): string
    {
        return '/ho-so-du-hoc/'.$this->file->id.'/tien-do/'.($row ?? $this->row())->id;
    }

    private function payload(array $changes = [], ?TienDoHoSo $row = null): array
    {
        $row ??= $this->row();

        return array_replace(['phien_ban' => $row->phien_ban, 'trang_thai' => 'PROCESSING',
            'ngay_bat_dau' => now()->subDays(3)->format('Y-m-d\TH:i:sP'), 'ngay_hoan_thanh' => null,
            'ghi_chu' => 'SECRET_NOTE', 'noi_dung_cong_khai' => 'Đang xử lý công việc', 'ly_do_khong_ap_dung' => null, 'ly_do_thay_doi' => null], $changes);
    }

    private function update(array $changes = [], ?NguoiDung $user = null, ?TienDoHoSo $row = null): TestResponse
    {
        return $this->api('PATCH', $this->url($row), $this->payload($changes, $row), $user ?? $this->admin);
    }

    private function tree(?NguoiDung $user = null): TestResponse
    {
        return $this->api('GET', '/ho-so-du-hoc/'.$this->file->id.'/tien-do', [], $user ?? $this->admin);
    }

    public function test_migration_preserves_initial_rows_and_get_exposes_capabilities_without_fake_history(): void
    {
        $this->assertDatabaseCount('tien_do_ho_so', 36);
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
        $this->tree()->assertOk()->assertJsonPath('data.quyen.can_cap_nhat', true)->assertJsonPath('data.items.0.phien_ban', 0)
            ->assertJsonPath('data.items.0.can_cap_nhat', true)->assertJsonPath('data.items.2.can_cap_nhat', false)
            ->assertJsonPath('data.items.2.buoc_con.0.can_cap_nhat', false);
        $this->tree($this->student)->assertOk()->assertJsonPath('data.quyen.can_cap_nhat', false);
        $this->api('GET', $this->url().'/lich-su', [], $this->student)->assertOk()->assertJsonCount(0, 'data.items');
    }

    public function test_admin_and_assigned_staff_can_update_and_replay_is_rejected(): void
    {
        $this->update()->assertOk()->assertJsonPath('data.phien_ban', 1);
        $this->update(['phien_ban' => 0], $this->staff)->assertStatus(409);
        $this->update(['noi_dung_cong_khai' => 'Thông tin mới'], $this->staff)->assertOk()->assertJsonPath('data.phien_ban', 2);
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 2);
        $this->assertSame($this->staff->id, $this->row()->nguoi_cap_nhat_id);
    }

    public function test_student_unassigned_staff_foreign_row_and_missing_auth_are_rejected(): void
    {
        $this->update([], $this->student)->assertForbidden();
        $this->update([], $this->account('STAFF'))->assertNotFound();
        $this->api('PATCH', $this->url(), $this->payload())->assertUnauthorized();
        $foreign = $this->otherFile->tienDoHoSo()->first();
        $this->update([], $this->admin, $foreign)->assertNotFound();
        $this->api('GET', $this->url($foreign).'/lich-su', [], $this->admin)->assertNotFound();
        $this->api('GET', '/ho-so-du-hoc/'.$this->otherFile->id.'/tien-do/'.$foreign->id.'/lich-su', [], $this->student)->assertNotFound();
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_closed_paused_cancelled_files_and_reassigned_staff_cannot_write(): void
    {
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $state) {
            $this->file->update(['trang_thai' => $state]);
            $this->update()->assertStatus(409);
            $this->update([], $this->staff)->assertNotFound();
        }
        $this->file->update(['trang_thai' => 'DANG_XU_LY', 'nhan_vien_id' => null]);
        $this->update([], $this->staff)->assertNotFound();
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_backend_rechecks_assignment_and_account_under_lock(): void
    {
        $fired = false;
        Event::listen('eloquent.retrieved: App\Models\HocSinh', function () use (&$fired) {
            if (! $fired) {
                $fired = true;
                DB::table('ho_so_du_hoc')->where('id', $this->file->id)->update(['nhan_vien_id' => null]);
            }
        });
        try {
            $this->update([], $this->staff)->assertNotFound();
        } finally {
            Event::forget('eloquent.retrieved: App\Models\HocSinh');
        }
        $this->assertTrue($fired);
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
        $this->staff->nhanVien()->update(['trang_thai' => 'NGHI_LAM']);
        $this->update([], $this->staff)->assertNotFound();
        $this->admin->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->assertContains($this->update()->status(), [401, 403]);
    }

    public function test_both_computed_steps_and_catalog_fields_are_protected(): void
    {
        foreach ([2, 13] as $index) {
            $this->update([], null, $this->row($index))->assertUnprocessable();
        }
        foreach (['ma_giai_doan' => 'OTHER', 'thu_tu' => 9, 'nguoi_cap_nhat_id' => 99, 'ho_so_du_hoc_id' => 2, 'phan_tram' => 100] as $field => $value) {
            $this->update([$field => $value])->assertUnprocessable();
        }
        GiaiDoanHoSo::whereKey(102)->update(['cach_xac_dinh' => 'THU_CONG']);
        $this->update([], null, $this->row(2))->assertUnprocessable();
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_each_manual_state_and_public_supplement_content(): void
    {
        $this->update()->assertOk();
        $this->update(['trang_thai' => 'NEEDS_SUPPLEMENT', 'noi_dung_cong_khai' => 'Bổ sung thông tin lịch hẹn'])->assertOk();
        $this->tree($this->student)->assertJsonPath('data.items.0.trang_thai_hieu_luc', 'NEEDS_SUPPLEMENT')
            ->assertJsonPath('data.items.0.noi_dung_cong_khai', 'Bổ sung thông tin lịch hẹn');
        $this->update(['trang_thai' => 'NOT_APPLICABLE', 'ly_do_khong_ap_dung' => 'Không yêu cầu'])->assertOk();
        $this->update(['trang_thai' => 'NOT_STARTED', 'ngay_bat_dau' => null, 'ly_do_thay_doi' => 'Khôi phục áp dụng'])->assertOk();
        $this->update(['trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => now()->subDay()->format('Y-m-d\TH:i:sP')])->assertOk();
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 5);
    }

    public function test_dates_must_be_real_explicit_ordered_and_not_future(): void
    {
        $tomorrow = now()->addDay()->format('Y-m-d\TH:i:sP');
        foreach ([['ngay_bat_dau' => null], ['ngay_bat_dau' => $tomorrow], ['ngay_bat_dau' => '2026-02-30T10:00:00+07:00'],
            ['trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => null], ['trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => $tomorrow],
            ['trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => now()->subDays(4)->format('Y-m-d\TH:i:sP')],
            ['ngay_hoan_thanh' => now()->subDay()->format('Y-m-d\TH:i:sP')]] as $invalid) {
            $this->update($invalid)->assertUnprocessable();
        }
        $this->assertNull($this->row()->ngay_bat_dau);
        $this->assertSame(0, $this->row()->phien_ban);
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_dates_with_timezone_are_normalized_without_using_now(): void
    {
        $this->update(['ngay_bat_dau' => '2020-01-01T08:30:00+07:00', 'trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => '2020-01-02T09:00:00+07:00'])->assertOk();
        $this->assertSame('2020-01-01 01:30:00', $this->row()->ngay_bat_dau->format('Y-m-d H:i:s'));
        $this->assertSame('2020-01-02 02:00:00', $this->row()->ngay_hoan_thanh->format('Y-m-d H:i:s'));
    }

    public function test_supplement_and_exemption_need_content_and_core_milestones_cannot_be_exempt(): void
    {
        $this->update(['trang_thai' => 'NEEDS_SUPPLEMENT', 'noi_dung_cong_khai' => '  '])->assertUnprocessable();
        $this->update(['trang_thai' => 'NOT_APPLICABLE', 'ly_do_khong_ap_dung' => '  '])->assertUnprocessable();
        foreach ([10, 12] as $index) {
            $this->update(['trang_thai' => 'NOT_APPLICABLE', 'ly_do_khong_ap_dung' => 'Bỏ qua'], null, $this->row($index))->assertUnprocessable();
        }
    }

    public function test_reopen_retains_old_completion_in_history_and_requires_reason(): void
    {
        $end = now()->subDay()->format('Y-m-d\TH:i:sP');
        $this->update(['trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => $end])->assertOk();
        $original = $this->row();
        $this->update()->assertUnprocessable()->assertJsonValidationErrors('ly_do_thay_doi');
        $this->update(['ly_do_thay_doi' => 'Mở lại để xác minh'])->assertOk();
        $this->assertNull($this->row()->ngay_hoan_thanh);
        $events = $this->row()->lichSu()->orderBy('id')->get();
        $this->assertTrue($events[0]->ngay_hoan_thanh_sau->equalTo($original->ngay_hoan_thanh));
        $this->assertTrue($events[1]->ngay_hoan_thanh_truoc->equalTo($original->ngay_hoan_thanh));
        $this->assertSame('COMPLETED', $events[1]->trang_thai_truoc);
        $this->assertSame('Mở lại để xác minh', $events[1]->ly_do_thay_doi);
    }

    public function test_correcting_recorded_date_requires_reason_and_retains_exact_snapshots(): void
    {
        $this->update()->assertOk();
        $before = $this->row();
        $changed = ['ngay_bat_dau' => now()->subDays(4)->format('Y-m-d\TH:i:sP'), 'ghi_chu' => 'SECRET_CORRECTION', 'noi_dung_cong_khai' => 'Ngày đã xác minh'];
        $this->update($changed)->assertUnprocessable();
        $this->update([...$changed, 'ly_do_thay_doi' => 'Xác minh lại ngày'])->assertOk();
        $event = $this->row()->lichSu()->orderByDesc('id')->first();
        $this->assertTrue($event->ngay_bat_dau_truoc->equalTo($before->ngay_bat_dau));
        $this->assertSame('SECRET_NOTE', $event->ghi_chu_truoc);
        $this->assertSame('SECRET_CORRECTION', $event->ghi_chu_sau);
        $this->assertSame($this->file->id, $event->ho_so_du_hoc_id);
        $this->assertSame($this->admin->id, $event->nguoi_cap_nhat_id);
    }

    public function test_aba_version_conflict_and_identical_requests_never_overwrite_or_duplicate(): void
    {
        $this->update()->assertOk();
        $this->update(['trang_thai' => 'NOT_STARTED', 'ngay_bat_dau' => null, 'ly_do_thay_doi' => 'Đính chính trạng thái'])->assertOk();
        $this->update(['phien_ban' => 0])->assertStatus(409);
        $this->update()->assertOk();
        $current = $this->row();
        $same = $this->payload(['ngay_bat_dau' => $current->ngay_bat_dau->format('Y-m-d\TH:i:sP')], $current);
        $this->api('PATCH', $this->url(), $same, $this->admin)->assertStatus(409);
        $this->assertSame(3, $this->row()->phien_ban);
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 3);
    }

    public function test_history_failure_rolls_back_row_version_actor_and_history(): void
    {
        $before = $this->row()->getAttributes();
        $this->withoutExceptionHandling();
        Event::listen('eloquent.creating: '.LichSuTienDoHoSo::class, fn () => throw new RuntimeException('Simulated history failure'));
        try {
            $this->update();
            $this->fail('Expected history failure');
        } catch (RuntimeException $error) {
            $this->assertSame('Simulated history failure', $error->getMessage());
        } finally {
            Event::forget('eloquent.creating: '.LichSuTienDoHoSo::class);
        }
        $this->assertSame($before, $this->row()->getAttributes());
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_database_failure_is_sanitized_and_rolls_back_the_entire_update(): void
    {
        $before = $this->row()->getAttributes();
        Event::listen('eloquent.creating: '.LichSuTienDoHoSo::class, function ($history) {
            $history->ho_so_du_hoc_id = $this->otherFile->id;
        });
        try {
            $response = $this->update()->assertStatus(503);
            $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        } finally {
            Event::forget('eloquent.creating: '.LichSuTienDoHoSo::class);
        }
        $this->assertSame($before, $this->row()->getAttributes());
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_missing_t2_schema_keeps_t1_readable_and_blocks_writes_and_history(): void
    {
        (require database_path('migrations/2026_10_12_000002_add_timeline_update_history.php'))->down();
        $this->tree()->assertOk()->assertJsonPath('data.quyen.t2_san_sang', false)
            ->assertJsonPath('data.quyen.can_cap_nhat', false);
        $this->update(['phien_ban' => 0])->assertStatus(503);
        $this->api('GET', $this->url().'/lich-su', [], $this->admin)->assertStatus(503);
        $this->assertDatabaseCount('tien_do_ho_so', 36);
        $this->assertSame('NOT_STARTED', $this->row()->trang_thai);
    }

    public function test_migration_preserves_legacy_dates_and_notes_without_publishing_or_inventing_history(): void
    {
        $migration = require database_path('migrations/2026_10_12_000002_add_timeline_update_history.php');
        $migration->down();
        $row = $this->row();
        $row->update(['trang_thai' => 'COMPLETED', 'ngay_bat_dau' => '2020-01-01 08:00:00',
            'ngay_hoan_thanh' => '2020-01-02 08:00:00', 'ghi_chu' => 'LEGACY_PRIVATE', 'nguoi_cap_nhat_id' => $this->admin->id]);
        $before = $row->fresh()->getAttributes();
        TienDoT2SqliteSchema::create();
        $this->assertSame($before, array_intersect_key($row->fresh()->getAttributes(), $before));
        $this->assertNull($row->fresh()->noi_dung_cong_khai);
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
        $this->assertStringNotContainsString('LEGACY_PRIVATE', $this->tree($this->student)->assertOk()->getContent());
        $this->update(['ngay_bat_dau' => '2020-01-01T08:00:00+00:00', 'ly_do_thay_doi' => 'Mở lại bước cũ'])->assertOk();
        $this->assertDatabaseHas('lich_su_tien_do_ho_so', ['phien_ban' => 1, 'ghi_chu_truoc' => 'LEGACY_PRIVATE',
            'trang_thai_truoc' => 'COMPLETED', 'ngay_hoan_thanh_truoc' => '2020-01-02 08:00:00']);
    }

    public function test_student_tree_and_history_have_only_public_content_with_lazy_pagination(): void
    {
        $this->update()->assertOk();
        $this->update(['noi_dung_cong_khai' => 'Public second', 'ghi_chu' => 'SECRET_SECOND'])->assertOk();
        $tree = $this->tree($this->student)->assertOk();
        $history = $this->api('GET', $this->url().'/lich-su?per_page=1', [], $this->student)->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.items.0.noi_dung_cong_khai_sau', 'Public second');
        foreach ([$tree, $history] as $response) {
            foreach (['SECRET', 'ghi_chu', 'ly_do_thay_doi', 'ly_do_khong_ap_dung', 'nguoi_cap_nhat_id'] as $private) {
                $this->assertStringNotContainsString($private, $response->getContent());
            }
        }
        $this->api('GET', $this->url().'/lich-su?per_page=1&page=2', [], $this->admin)->assertOk()
            ->assertJsonPath('data.items.0.ghi_chu_sau', 'SECRET_NOTE')->assertJsonPath('data.items.0.nguoi_cap_nhat_id', $this->admin->id);
        $this->api('GET', $this->url().'/lich-su?per_page=101', [], $this->admin)->assertUnprocessable();
        $this->file->update(['trang_thai' => 'DA_DONG']);
        $this->api('GET', $this->url().'/lich-su', [], $this->student)->assertOk();
    }

    public function test_updating_later_step_leaves_previous_steps_and_all_sources_unchanged(): void
    {
        $this->create()->assertCreated();
        $tables = ['giai_doan_ho_so', 'ho_so_du_hoc', 'giay_to_ho_so', 'dang_ky_truong', 'lich_su_dang_ky_truong', 'lich_su_chon_truong'];
        $before = collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->get()->toJson()]);
        $otherSteps = $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', '!=', 106)->get()->toJson();
        $this->update(['trang_thai' => 'COMPLETED', 'ngay_hoan_thanh' => now()->subDay()->format('Y-m-d\TH:i:sP')], null, $this->row(6))->assertOk();
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->get()->toJson());
        }
        $this->assertSame($otherSteps, $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', '!=', 106)->get()->toJson());
    }

    public function test_history_cannot_be_updated_deleted_and_rollback_refuses_data_loss(): void
    {
        $this->update()->assertOk();
        $event = LichSuTienDoHoSo::first();
        foreach (['update', 'delete'] as $action) {
            try {
                $action === 'update' ? $event->update(['ghi_chu_sau' => 'erase']) : $event->delete();
                $this->fail('History is immutable');
            } catch (\LogicException $error) {
                $this->assertNotEmpty($error->getMessage());
            }
        }
        foreach (['PATCH', 'DELETE', 'POST'] as $method) {
            $this->api($method, $this->url().'/lich-su', [], $this->admin)->assertStatus(405);
        }
        $migration = require database_path('migrations/2026_10_12_000002_add_timeline_update_history.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }

    public function test_history_database_constraints_enforce_owner_version_and_valid_after_state(): void
    {
        $this->update()->assertOk();
        $base = LichSuTienDoHoSo::first()->getAttributes();
        unset($base['id']);
        foreach ([[], ['phien_ban' => 2, 'ho_so_du_hoc_id' => $this->otherFile->id], ['phien_ban' => 2, 'trang_thai_sau' => 'COMPLETED'],
            ['phien_ban' => 2, 'trang_thai_sau' => 'NEEDS_SUPPLEMENT', 'noi_dung_cong_khai_sau' => ' '], ['phien_ban' => 0]] as $invalid) {
            try {
                DB::table('lich_su_tien_do_ho_so')->insert(array_replace($base, $invalid));
                $this->fail('Constraint should reject history');
            } catch (QueryException) {
                $this->assertDatabaseCount('lich_su_tien_do_ho_so', 1);
            }
        }
    }
}
