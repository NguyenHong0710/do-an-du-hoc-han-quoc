<?php

namespace Tests\Feature;

use App\Models\ChuongTrinhTruong;
use App\Models\DangKyTruong;
use App\Models\LichSuDangKyTruong;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\Support\DangKyTruongTestCase;

class DangKyTruongTest extends DangKyTruongTestCase
{
    public function test_multiple_schools_preserve_file_and_initial_history(): void
    {
        $before = $this->file->fresh()->getAttributes();
        foreach ([1, 2] as $program) {
            $this->create($program)->assertCreated()->assertJsonPath('data.trang_thai', 'CHUAN_BI');
        }
        $this->assertDatabaseCount('dang_ky_truong', 2);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
        $this->assertSame($before, $this->file->fresh()->getAttributes());
        $this->assertDatabaseHas('lich_su_dang_ky_truong', ['su_kien' => 'TAO', 'trang_thai_truoc' => null,
            'trang_thai_sau' => 'CHUAN_BI', 'nguoi_thuc_hien_id' => $this->admin->id]);
        $this->api('GET', $this->path().'?per_page=1', [], $this->admin)->assertOk()
            ->assertJsonPath('data.pagination.total', 2)->assertJsonCount(1, 'data.items');
    }

    public function test_duplicate_is_blocked_before_and_after_withdrawal_but_other_file_is_allowed(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        $this->create()->assertConflict();
        $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Đổi nguyện vọng'], $this->admin)->assertOk();
        $this->create()->assertConflict();
        $this->create(1, $this->admin, $this->otherFile)->assertCreated();
        $this->api('GET', $this->path().'/chuong-trinh', [], $this->admin)->assertOk()->assertJsonPath('data.pagination.total', 1);
        $this->assertDatabaseCount('dang_ky_truong', 2);
    }

    public function test_withdraw_requires_reason_preserves_record_and_rejects_stale_retries(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        foreach ([[], ['ly_do' => null], ['ly_do' => '   '], ['ly_do' => ['invalid']], ['ly_do' => str_repeat('a', 4001)]] as $data) {
            $this->api('PATCH', $this->path().'/'.$id.'/rut', $data, $this->admin)->assertUnprocessable();
        }
        $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => '  Lý do nội bộ  '], $this->staff)->assertOk()
            ->assertJsonPath('data.trang_thai', 'RUT')->assertJsonPath('data.ly_do_rut', 'Lý do nội bộ');
        $this->assertDatabaseCount('dang_ky_truong', 1);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
        $this->assertDatabaseHas('lich_su_dang_ky_truong', ['dang_ky_truong_id' => $id, 'su_kien' => 'RUT',
            'trang_thai_truoc' => 'CHUAN_BI', 'trang_thai_sau' => 'RUT', 'ly_do' => 'Lý do nội bộ', 'nguoi_thuc_hien_id' => $this->staff->id]);
        $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Gửi lại'], $this->admin)->assertConflict();
        $this->api('DELETE', $this->path().'/'.$id, [], $this->admin)->assertStatus(405);
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 2);
    }

    public function test_non_active_files_are_read_only_for_admin_and_student_and_invisible_to_staff(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $status) {
            $this->file->update(['trang_thai' => $status]);
            foreach ([$this->admin, $this->student] as $reader) {
                $this->api('GET', $this->path(), [], $reader)->assertOk();
            }
            $this->create(2)->assertConflict();
            $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Rút'], $this->admin)->assertConflict();
            $this->api('GET', $this->path(), [], $this->staff)->assertNotFound();
            $this->create(2, $this->staff)->assertNotFound();
            $this->api('GET', '/ho-so-dang-ky', [], $this->staff)->assertOk()->assertJsonPath('data.pagination.total', 0);
        }
        $this->assertDatabaseCount('lich_su_dang_ky_truong', 1);
    }

    public function test_staff_scope_covers_every_endpoint_and_assignment_changes(): void
    {
        $own = $this->create(1, $this->staff)->assertCreated()->json('data.id');
        $other = $this->create(1, $this->admin, $this->otherFile)->assertCreated()->json('data.id');
        $this->api('GET', '/ho-so-dang-ky', [], $this->staff)->assertOk()->assertJsonPath('data.pagination.total', 1);
        foreach (['', '/'.$other, '/'.$other.'/lich-su', '/chuong-trinh'] as $suffix) {
            $this->api('GET', $this->path($this->otherFile).$suffix, [], $this->staff)->assertNotFound();
        }
        $this->create(2, $this->staff, $this->otherFile)->assertNotFound();
        $this->api('PATCH', $this->path($this->otherFile).'/'.$other.'/rut', ['ly_do' => 'Rút'], $this->staff)->assertNotFound();
        // A valid registration ID must still belong to the file in the URL.
        $this->api('GET', $this->path().'/'.$other, [], $this->staff)->assertNotFound();
        $this->api('PATCH', $this->path().'/'.$other.'/rut', ['ly_do' => 'Rút'], $this->admin)->assertNotFound();
        $this->file->update(['nhan_vien_id' => null]);
        $this->api('GET', $this->path().'/'.$own, [], $this->staff)->assertNotFound();
        $this->api('PATCH', $this->path().'/'.$own.'/rut', ['ly_do' => 'Rút'], $this->staff)->assertNotFound();
    }

    public function test_inactive_employee_cannot_access_assigned_files(): void
    {
        $this->staff->nhanVien()->update(['trang_thai' => 'NGHI_LAM']);
        $this->api('GET', '/ho-so-dang-ky', [], $this->staff)->assertOk()->assertJsonPath('data.pagination.total', 0);
        $this->create(1, $this->staff)->assertNotFound();
    }

    public function test_student_only_reads_own_safe_registration_and_history(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Bí mật rút'], $this->admin)->assertOk();
        foreach ([$this->path(), $this->path().'/'.$id, $this->path().'/'.$id.'/lich-su', '/ho-so-dang-ky'] as $path) {
            $response = $this->api('GET', $path, [], $this->student)->assertOk();
            $this->assertStringNotContainsString('Bí mật', $response->getContent());
            $this->assertDoesNotMatchRegularExpression('/"(?:ghi_chu|ly_do|ly_do_rut|nguoi_thuc_hien_id|nguoi_tao_id)"\s*:/', $response->getContent());
        }
        $this->api('GET', '/ho-so-dang-ky', [], $this->student)->assertJsonPath('data.pagination.total', 1);
        $this->api('GET', $this->path($this->otherFile), [], $this->student)->assertNotFound();
        $this->api('GET', $this->path($this->otherFile).'/'.$id.'/lich-su', [], $this->student)->assertNotFound();
        $this->create(2, $this->student)->assertForbidden();
        $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Rút'], $this->student)->assertForbidden();
        $this->api('GET', $this->path().'/chuong-trinh', [], $this->student)->assertForbidden();
    }

    public function test_no_b2_fields_or_arbitrary_status_updates_are_accepted(): void
    {
        foreach (['DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT', 'RUT', 'CHUAN_BI'] as $state) {
            $this->api('POST', $this->path(), ['chuong_trinh_truong_id' => 1, 'trang_thai' => $state], $this->admin)
                ->assertUnprocessable()->assertJsonValidationErrors('trang_thai');
        }
        foreach (['ngay_nop', 'ngay_phong_van', 'ngay_ket_qua', 'ngay_rut', 'noi_dung_ket_qua', 'chot_giay_to_luc',
            'nguoi_chot_giay_to_id', 'nguoi_tao_id', 'nguoi_cap_nhat_id', 'ho_so_du_hoc_id', 'id'] as $field) {
            $this->api('POST', $this->path(), ['chuong_trinh_truong_id' => 1, $field => null], $this->admin)->assertUnprocessable();
        }
        $id = $this->create()->assertCreated()->json('data.id');
        $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Rút', 'trang_thai' => 'DAU'], $this->admin)->assertUnprocessable();
        $this->api('PUT', $this->path().'/'.$id, ['trang_thai' => 'DAU'], $this->admin)->assertStatus(405);
        $this->api('PATCH', $this->path().'/'.$id.'/trang-thai', ['trang_thai' => 'DA_NOP'], $this->admin)->assertNotFound();
        $this->assertSame('CHUAN_BI', DangKyTruong::findOrFail($id)->trang_thai);
    }

    public function test_program_validity_is_rechecked_and_missing_deadline_is_explicit(): void
    {
        $this->api('POST', $this->path(), ['chuong_trinh_truong_id' => 999], $this->admin)->assertUnprocessable();
        foreach ([['chuong_trinh_truong', 'AN'], ['truong', 'NHAP'], ['he_du_hoc', 'NGUNG_HOAT_DONG'], ['khu_vuc', 'NGUNG_HOAT_DONG']] as [$table, $status]) {
            $old = DB::table($table)->where('id', 1)->value('trang_thai');
            DB::table($table)->where('id', 1)->update(['trang_thai' => $status]);
            $this->create()->assertUnprocessable();
            $options = $this->api('GET', $this->path().'/chuong-trinh', [], $this->admin)->assertOk()->json('data.items');
            $this->assertNotContains(1, array_column($options, 'id'));
            DB::table($table)->where('id', 1)->update(['trang_thai' => $old]);
        }
        DB::table('chuong_trinh_nganh')->insert(['chuong_trinh_truong_id' => 1, 'nganh_hoc_id' => 1]);
        DB::table('nganh_hoc')->where('id', 1)->update(['trang_thai' => 'NGUNG_HOAT_DONG']);
        $this->create()->assertUnprocessable();
        DB::table('nganh_hoc')->where('id', 1)->update(['trang_thai' => 'HOAT_DONG']);
        $program = ChuongTrinhTruong::findOrFail(1);
        $program->update(['han_nop_ho_so' => now('Asia/Ho_Chi_Minh')->subDay()->toDateString()]);
        $this->create()->assertUnprocessable();
        $program->update(['ngay_mo_don' => now('Asia/Ho_Chi_Minh')->addMonth()->toDateString(), 'han_nop_ho_so' => null]);
        $this->api('GET', $this->path().'/chuong-trinh?search=CT1', [], $this->admin)->assertOk()
            ->assertJsonPath('data.items.0.can_xac_minh_han_nop', true);
        $this->create()->assertCreated();
        $program->update(['trang_thai' => 'AN']);
        $this->api('GET', $this->path(), [], $this->student)->assertOk()->assertJsonPath('data.pagination.total', 1);
    }

    public function test_deadline_today_is_allowed_by_business_timezone(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 9)->setTime(18, 0));
        ChuongTrinhTruong::whereKey(1)->update(['han_nop_ho_so' => now('Asia/Ho_Chi_Minh')->toDateString()]);
        $this->create()->assertCreated();
    }

    public function test_registered_program_core_is_locked_even_after_withdrawal(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        foreach ([false, true] as $withdrawn) {
            if ($withdrawn) {
                $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Rút'], $this->admin)->assertOk();
            }
            foreach ([['truong_id' => 2], ['he_du_hoc_id' => 2], ['nam_tuyen_sinh' => 2028],
                ['thang_nhap_hoc' => 6], ['nganh_hoc_ids' => [1]]] as $payload) {
                $this->api('PUT', '/chuong-trinh-truong/1', $payload, $this->admin)->assertUnprocessable();
            }
            $this->api('GET', '/chuong-trinh-truong/1', [], $this->admin)->assertOk()
                ->assertJsonPath('data.co_ho_so', false)->assertJsonPath('data.co_dang_ky', true);
            $this->api('PUT', '/chuong-trinh-truong/1', ['thong_tin_hoc_bong' => 'Thông báo mới'], $this->admin)->assertOk();
        }
        $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
    }

    public function test_history_failure_rolls_back_creation_and_withdrawal(): void
    {
        foreach (['create', 'withdraw'] as $operation) {
            $id = $operation === 'withdraw' ? $this->create()->assertCreated()->json('data.id') : null;
            $count = DangKyTruong::count();
            $events = LichSuDangKyTruong::count();
            LichSuDangKyTruong::created(fn () => throw new RuntimeException('History failed'));
            $this->withoutExceptionHandling();
            try {
                if ($operation === 'create') {
                    $this->create();
                } else {
                    $this->api('PATCH', $this->path().'/'.$id.'/rut', ['ly_do' => 'Rút'], $this->admin);
                }
                $this->fail('Expected transaction rollback.');
            } catch (RuntimeException $exception) {
                $this->assertSame('History failed', $exception->getMessage());
            } finally {
                LichSuDangKyTruong::flushEventListeners();
                $this->withExceptionHandling();
            }
            $this->assertDatabaseCount('dang_ky_truong', $count);
            $this->assertDatabaseCount('lich_su_dang_ky_truong', $events);
            if ($id) {
                $row = DangKyTruong::findOrFail($id);
                $this->assertSame('CHUAN_BI', $row->trang_thai);
                $this->assertNull($row->ngay_rut);
            }
        }
    }

    public function test_database_restricts_duplicates_deletes_and_invalid_withdrawal(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        $row = DangKyTruong::findOrFail($id)->getAttributes();
        unset($row['id']);
        foreach ([fn () => DB::table('dang_ky_truong')->insert($row),
            fn () => DB::table('dang_ky_truong')->where('id', $id)->delete(),
            fn () => $this->file->delete(),
            fn () => ChuongTrinhTruong::findOrFail(1)->delete(),
            fn () => DB::table('dang_ky_truong')->where('id', $id)->update(['trang_thai' => 'RUT']),
            fn () => DB::table('dang_ky_truong')->where('id', $id)->update(['chot_giay_to_luc' => now()])] as $write) {
            try {
                $write();
                $this->fail('Expected database constraint failure.');
            } catch (QueryException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
        $this->assertDatabaseCount('dang_ky_truong', 1);
    }

    public function test_guests_are_rejected_and_part_a_routes_stay_admin_only(): void
    {
        foreach (['/ho-so-dang-ky', $this->path(), $this->path().'/1', $this->path().'/1/lich-su'] as $path) {
            $this->api('GET', $path)->assertUnauthorized();
        }
        foreach ([$this->staff, $this->student] as $user) {
            foreach ([['GET', '/ho-so-du-hoc'], ['GET', '/ho-so-du-hoc/'.$this->file->id],
                ['POST', '/ho-so-du-hoc'], ['PUT', '/ho-so-du-hoc/'.$this->file->id],
                ['PATCH', '/ho-so-du-hoc/'.$this->file->id.'/trang-thai']] as [$method, $path]) {
                $this->api($method, $path, [], $user)->assertForbidden();
            }
        }
    }
}
