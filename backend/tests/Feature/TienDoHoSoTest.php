<?php

namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\GiaiDoanHoSo;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Support\KhoiTaoHoSoDuHoc;
use App\Support\XacNhanDanhSachGiayTo;
use App\Support\XuLyGiayTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\DangKyTruongTestCase;
use Tests\Support\GiayToSqliteSchema;
use Tests\Support\ReviewDocumentFixtures;
use Tests\Support\TruongSqliteSchema;

class TienDoHoSoTest extends DangKyTruongTestCase
{
    use ReviewDocumentFixtures;

    protected function setUp(): void
    {
        parent::setUp(); // The shared fixture guards SQLite :memory: before all writes.
        Storage::fake(XuLyGiayTo::DISK);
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
    }

    private function timeline(?NguoiDung $user = null, ?HoSoDuHoc $file = null): TestResponse
    {
        return $this->api('GET', '/ho-so-du-hoc/'.($file ?? $this->file)->id.'/tien-do', [], $user ?? $this->admin);
    }

    private function documents(array $states, bool $confirmed = false): void
    {
        foreach ($states as $i => $state) {
            $id = DB::table('loai_giay_to')->insertGetId(['ma_loai' => 'DOC'.($i + 1), 'ten_loai' => 'Giấy '.($i + 1)]);
            $doc = $this->file->giayToHoSo()->create(['loai_giay_to_id' => $id, 'trang_thai' => $state,
                'ly_do_khong_yeu_cau' => $state === 'NOT_REQUIRED' ? 'Được miễn' : null,
                'noi_dung_yeu_cau_bo_sung' => $state === 'NEEDS_SUPPLEMENT' ? 'Cần nộp bản rõ hơn' : null,
                'ghi_chu' => 'SECRET_DOCUMENT']);
            if (in_array($state, ['COMPLETED', 'SUBMITTED', 'PROCESSING'])) {
                $this->documentFile($doc, $state === 'COMPLETED' ? 'CHAP_NHAN' : 'CHO_DUYET');
            }
        }
        if ($confirmed) {
            $docs = $this->file->giayToHoSo()->with(['loaiGiayTo', 'phienBanHienTai'])->withMax('lichSu', 'id')->orderBy('id')->get();
            $review = XacNhanDanhSachGiayTo::review($this->file->fresh(), $docs, $this->admin);
            if ($review['can_xac_nhan']) {
                XacNhanDanhSachGiayTo::confirm($this->admin, (string) $this->file->id, $review['ma_ra_soat']);
            } else {
                $this->file->update(['chot_giay_to_luc' => now(), 'nguoi_chot_giay_to_id' => $this->admin->id]); // Legacy scope confirmation.
            }
        }
    }

    private function stage(int $index, string $state): void
    {
        $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', 100 + $index)->firstOrFail()->update([
            'trang_thai' => $state, 'ngay_bat_dau' => in_array($state, ['COMPLETED', 'PROCESSING']) ? now()->subDays(2) : null,
            'ngay_hoan_thanh' => $state === 'COMPLETED' ? now()->subDay() : null,
            'ly_do_khong_ap_dung' => $state === 'NOT_APPLICABLE' ? 'SECRET_EXEMPTION' : null,
            'ghi_chu' => 'SECRET_TIMELINE', 'nguoi_cap_nhat_id' => $this->admin->id,
        ]);
    }

    public function test_initial_tree_uses_codes_not_seed_ids_and_unconfirmed_is_not_zero_percent(): void
    {
        $this->documents(array_fill(0, 10, 'NOT_SUBMITTED'));
        $r = $this->timeline()->assertOk()->assertJsonCount(13, 'data.items')->assertJsonCount(5, 'data.items.2.buoc_con')
            ->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 0)->assertJsonPath('data.tong_hop.du_cau_truc', true)
            ->assertJsonPath('data.tong_hop.phan_tram', null)->assertJsonPath('data.giay_to.phan_tram_tam_tinh', 0)
            ->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'NOT_STARTED')->assertJsonPath('data.quyen.can_cap_nhat', false);
        $this->assertContains('GIAY_TO_CHUA_XAC_NHAN', array_column($r->json('data.canh_bao'), 'ma'));
        $this->assertSame(KhoiTaoHoSoDuHoc::CHINH, array_column($r->json('data.items'), 'ma_giai_doan'));
        $this->assertNull($r->json('data.items.0.cap_nhat_luc'));
    }

    public function test_document_ratio_and_equal_level_weights_match_business_example_without_rounding(): void
    {
        $this->documents([...array_fill(0, 6, 'COMPLETED'), 'NOT_SUBMITTED', 'NOT_SUBMITTED', 'NOT_REQUIRED', 'NOT_REQUIRED'], true);
        $this->stage(0, 'COMPLETED');
        $this->stage(1, 'COMPLETED');
        $r = $this->timeline()->assertOk()->assertJsonPath('data.giay_to.so_ap_dung', 8)->assertJsonPath('data.giay_to.phan_tram', null)->assertJsonPath('data.giay_to.phan_tram_tam_tinh', 75)
            ->assertJsonPath('data.items.2.phan_tram', null)->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 2);
        $this->assertNull($r->json('data.tong_hop.phan_tram'));
    }

    public function test_completed_children_count_as_only_one_main_stage(): void
    {
        $this->documents(['COMPLETED'], true);
        foreach (range(14, 17) as $i) {
            $this->stage($i, 'COMPLETED');
        }
        $r = $this->timeline()->assertOk()->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'COMPLETED')
            ->assertJsonPath('data.items.2.ngay_hoan_thanh', null)->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 1);
        $this->assertEqualsWithDelta(100 / 13, $r->json('data.tong_hop.phan_tram'), 0.00000001);
    }

    public function test_all_documents_completed_without_confirmation_is_processing_and_total_unknown(): void
    {
        $this->documents(['COMPLETED', 'COMPLETED']);
        $this->timeline()->assertOk()->assertJsonPath('data.giay_to.phan_tram_tam_tinh', 100)
            ->assertJsonPath('data.items.2.buoc_con.0.trang_thai_hieu_luc', 'PROCESSING')
            ->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'PROCESSING')
            ->assertJsonPath('data.items.2.phan_tram', null)->assertJsonPath('data.tong_hop.phan_tram', null)
            ->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 0);
    }

    public function test_no_document_rows_is_missing_not_exempt(): void
    {
        $r = $this->timeline()->assertOk()->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'NOT_STARTED')
            ->assertJsonPath('data.giay_to.phan_tram_tam_tinh', null)->assertJsonPath('data.tong_hop.phan_tram', null);
        $this->assertContains('GIAY_TO_KHONG_DAY_DU', array_column($r->json('data.canh_bao'), 'ma'));
    }

    public function test_all_documents_exempt_are_excluded_without_requiring_confirmation(): void
    {
        $this->documents(['NOT_REQUIRED', 'NOT_REQUIRED']);
        $this->stage(14, 'COMPLETED');
        $r = $this->timeline()->assertOk()->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'NOT_APPLICABLE')
            ->assertJsonPath('data.giay_to.phan_tram', null)->assertJsonPath('data.items.2.phan_tram', 25);
        $this->assertEqualsWithDelta(25 / 13, $r->json('data.tong_hop.phan_tram'), 0.00000001);
    }

    public function test_all_stages_not_applicable_is_null_not_one_hundred(): void
    {
        $this->documents(['NOT_REQUIRED']);
        foreach (array_diff(range(0, 17), [2, 13]) as $i) {
            $this->stage($i, 'NOT_APPLICABLE');
        }
        $this->timeline()->assertOk()->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'NOT_APPLICABLE')
            ->assertJsonPath('data.tong_hop.so_giai_doan_ap_dung', 0)->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 0)
            ->assertJsonPath('data.tong_hop.phan_tram', null);
    }

    public function test_document_supplement_reduces_derived_progress_but_keeps_real_later_milestones(): void
    {
        $this->documents(['COMPLETED', 'COMPLETED'], true);
        $this->stage(10, 'COMPLETED');
        $this->file->giayToHoSo()->first()->update(['trang_thai' => 'NEEDS_SUPPLEMENT', 'noi_dung_yeu_cau_bo_sung' => 'Nộp lại bản rõ hơn']);
        $this->timeline()->assertOk()->assertJsonPath('data.giay_to.phan_tram', null)->assertJsonPath('data.giay_to.phan_tram_tam_tinh', 50)
            ->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'NEEDS_SUPPLEMENT')
            ->assertJsonPath('data.items.10.trang_thai_hieu_luc', 'COMPLETED');
    }

    public function test_missing_child_does_not_complete_parent_or_repair_database(): void
    {
        $this->documents(['NOT_REQUIRED']);
        foreach (range(14, 17) as $i) {
            $this->stage($i, 'COMPLETED');
        }
        $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', 117)->delete();
        $this->timeline()->assertOk()->assertJsonCount(5, 'data.items.2.buoc_con')->assertJsonPath('data.items.2.trang_thai_hieu_luc', null)
            ->assertJsonPath('data.items.2.phan_tram', null)->assertJsonPath('data.tong_hop.du_cau_truc', false)
            ->assertJsonPath('data.tong_hop.phan_tram', null);
        $this->assertSame(17, $this->file->tienDoHoSo()->count());
    }

    public function test_missing_main_and_invalid_structure_are_not_silently_omitted(): void
    {
        $this->documents(['COMPLETED'], true);
        $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', 100)->delete();
        $this->timeline()->assertOk()->assertJsonCount(13, 'data.items')->assertJsonPath('data.items.0.trang_thai_hieu_luc', null)
            ->assertJsonPath('data.tong_hop.phan_tram', null);
        GiaiDoanHoSo::whereKey(115)->update(['giai_doan_cha_id' => 101]);
        $this->timeline()->assertOk()->assertJsonPath('data.items.2.trang_thai_hieu_luc', null);
    }

    public function test_disabled_catalog_stage_is_kept_but_invalid_stored_computed_status_is_warned(): void
    {
        $this->documents(['COMPLETED'], true);
        GiaiDoanHoSo::whereKey(100)->update(['trang_thai' => 'NGUNG_HOAT_DONG', 'ten_giai_doan' => 'Tên đã đổi']);
        $this->timeline()->assertOk()->assertJsonPath('data.tong_hop.du_cau_truc', true)->assertJsonPath('data.items.0.ten_giai_doan', 'Tên đã đổi');
        $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', 113)->update(['trang_thai' => 'NOT_STARTED']);
        $this->timeline()->assertOk()->assertJsonPath('data.tong_hop.du_cau_truc', false)->assertJsonPath('data.tong_hop.phan_tram', null);
    }

    public function test_read_scope_and_missing_auth_match_existing_roles(): void
    {
        $this->api('GET', '/ho-so-du-hoc/'.$this->file->id.'/tien-do')->assertUnauthorized();
        foreach ([$this->admin, $this->staff, $this->student] as $user) {
            $this->timeline($user)->assertOk();
        }
        $this->timeline($this->staff, $this->otherFile)->assertNotFound();
        $this->timeline($this->student, $this->otherFile)->assertNotFound();
        $this->timeline($this->admin, $this->otherFile)->assertOk();
        $this->file->update(['nhan_vien_id' => null]);
        $this->timeline($this->staff)->assertNotFound();
    }

    public function test_closed_paused_cancelled_files_are_readable_by_admin_and_owner_but_not_staff(): void
    {
        $this->documents(['NOT_SUBMITTED']);
        foreach (['DA_DONG', 'TAM_DUNG', 'DA_HUY'] as $state) {
            $this->file->update(['trang_thai' => $state]);
            foreach ([$this->admin, $this->student] as $user) {
                $this->timeline($user)->assertOk()->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 0)
                    ->assertJsonPath('data.tong_hop.phan_tram', null);
            }
            $this->timeline($this->staff)->assertNotFound();
        }
    }

    public function test_inactive_staff_or_account_cannot_read(): void
    {
        $this->staff->nhanVien()->update(['trang_thai' => 'NGHI_LAM']);
        $this->timeline($this->staff)->assertNotFound();
        $this->student->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->assertContains($this->timeline($this->student)->status(), [401, 403]);
    }

    public function test_student_receives_public_document_requests_but_no_internal_notes_or_paths(): void
    {
        $this->documents(['NEEDS_SUPPLEMENT']);
        $this->stage(0, 'NEEDS_SUPPLEMENT');
        $this->stage(1, 'NOT_APPLICABLE');
        $this->create()->assertCreated();
        $r = $this->timeline($this->student)->assertOk()->assertJsonPath('data.giay_to.items.0.noi_dung_yeu_cau_bo_sung', 'Cần nộp bản rõ hơn');
        foreach (['SECRET', 'Bí mật', 'duong_dan_file', 'nguoi_cap_nhat_id', 'ghi_chu', 'ly_do_khong_ap_dung', 'password', 'email'] as $private) {
            $this->assertStringNotContainsString($private, $r->getContent());
        }
        $this->timeline($this->admin)->assertJsonPath('data.items.0.ghi_chu', 'SECRET_TIMELINE');
    }

    public function test_registration_outcomes_and_official_choice_are_context_only(): void
    {
        $this->documents(['NOT_SUBMITTED']);
        foreach ([1 => 'DAU', 2 => 'TRUOT'] as $program => $state) {
            $id = $this->create($program)->assertCreated()->json('data.id');
            DangKyTruong::findOrFail($id)->update(['trang_thai' => $state, 'ngay_nop' => now()->subDays(3),
                'ngay_ket_qua' => now()->subDay(), 'noi_dung_ket_qua' => 'Kết quả công khai']);
        }
        $r = $this->timeline($this->student)->assertOk()->assertJsonCount(2, 'data.dang_ky_truong.items')
            ->assertJsonPath('data.dang_ky_truong.items.0.ngay_phong_van', null)->assertJsonPath('data.dang_ky_truong.dang_ky_chinh_thuc_id', null);
        $this->assertSame(0, $r->json('data.tong_hop.so_giai_doan_hoan_thanh'));
        $this->file->update(['chuong_trinh_truong_id' => 1]);
        $this->timeline()->assertJsonPath('data.dang_ky_truong.can_ra_soat_lien_ket_cu', true);
        $this->file->lichSuChonTruong()->create(['dang_ky_truong_id' => 1, 'chuong_trinh_truoc_id' => null,
            'chuong_trinh_sau_id' => 1, 'su_kien' => 'CHON', 'nguoi_thuc_hien_id' => $this->admin->id]);
        $this->timeline()->assertJsonPath('data.dang_ky_truong.dang_ky_chinh_thuc_id', 1)
            ->assertJsonPath('data.items.4.trang_thai_hieu_luc', 'NOT_STARTED')->assertJsonPath('data.items.5.trang_thai_hieu_luc', 'NOT_STARTED')
            ->assertJsonPath('data.items.10.trang_thai_hieu_luc', 'NOT_STARTED');
    }

    public function test_get_issues_no_writes_and_has_no_mutation_route(): void
    {
        $this->documents(['COMPLETED'], true);
        $this->create()->assertCreated();
        $tables = ['giai_doan_ho_so', 'tien_do_ho_so', 'giay_to_ho_so', 'dang_ky_truong', 'lich_su_dang_ky_truong', 'ho_so_du_hoc', 'lich_su_chon_truong'];
        $before = collect($tables)->mapWithKeys(fn ($t) => [$t => DB::table($t)->orderBy('id')->get()->toJson()]);
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->timeline($this->student)->assertOk();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();
        foreach ($queries as $query) {
            $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|replace|alter|create|drop)\b/i', $query['query']);
        }
        foreach ($tables as $table) {
            $this->assertSame($before[$table], DB::table($table)->orderBy('id')->get()->toJson());
        }
        foreach (['POST', 'PATCH', 'PUT', 'DELETE'] as $method) {
            $this->api($method, '/ho-so-du-hoc/'.$this->file->id.'/tien-do', [], $this->admin)->assertStatus(405);
        }
    }

    public function test_all_effective_stages_complete_is_thirteen_not_eighteen(): void
    {
        $this->documents(['COMPLETED'], true);
        foreach (array_diff(range(0, 17), [2, 13]) as $i) {
            $this->stage($i, 'COMPLETED');
        }
        $this->timeline()->assertOk()->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 13)
            ->assertJsonPath('data.tong_hop.so_giai_doan_ap_dung', 13)->assertJsonPath('data.tong_hop.phan_tram', 100);
        $this->stage(0, 'NOT_APPLICABLE');
        $this->timeline()->assertOk()->assertJsonPath('data.tong_hop.so_giai_doan_hoan_thanh', 12)
            ->assertJsonPath('data.tong_hop.so_giai_doan_ap_dung', 12)->assertJsonPath('data.tong_hop.phan_tram', 100);
    }

    public function test_missing_catalog_and_extra_stage_are_reported_without_changing_canonical_tree(): void
    {
        $this->documents(['COMPLETED'], true);
        $this->file->tienDoHoSo()->where('giai_doan_ho_so_id', 100)->delete();
        $this->otherFile->tienDoHoSo()->where('giai_doan_ho_so_id', 100)->delete();
        GiaiDoanHoSo::whereKey(100)->delete();
        $this->timeline()->assertOk()->assertJsonCount(13, 'data.items')->assertJsonPath('data.items.0.ten_giai_doan', 'Tiếp nhận hồ sơ')
            ->assertJsonPath('data.items.0.trang_thai_hieu_luc', null)->assertJsonPath('data.tong_hop.phan_tram', null);
        $stage = GiaiDoanHoSo::create(['ma_giai_doan' => 'UNEXPECTED', 'ten_giai_doan' => 'Unexpected', 'thu_tu' => 14, 'cach_xac_dinh' => 'THU_CONG']);
        $this->file->tienDoHoSo()->create(['giai_doan_ho_so_id' => $stage->id, 'trang_thai' => 'NOT_STARTED']);
        $this->timeline()->assertJsonPath('data.tong_hop.so_ban_ghi_da_khoi_tao', 18)->assertJsonPath('data.tong_hop.du_cau_truc', false);
    }

    public function test_sources_belong_only_to_requested_file_and_scheduled_interview_does_not_advance_it(): void
    {
        $this->documents(['NOT_SUBMITTED']);
        $id = $this->create()->assertCreated()->json('data.id');
        DangKyTruong::findOrFail($id)->update(['trang_thai' => 'CHO_PHONG_VAN', 'ngay_nop' => now()->subDay(), 'ngay_phong_van' => now()->addDays(3)]);
        $this->create(2, $this->admin, $this->otherFile)->assertCreated();
        $this->otherFile->giayToHoSo()->create(['loai_giay_to_id' => 1, 'trang_thai' => 'NEEDS_SUPPLEMENT', 'noi_dung_yeu_cau_bo_sung' => 'OTHER_FILE_REQUEST']);
        $this->timeline($this->student)->assertOk()->assertJsonCount(1, 'data.dang_ky_truong.items')
            ->assertJsonCount(1, 'data.giay_to.items')->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'NOT_STARTED')
            ->assertJsonPath('data.items.4.trang_thai_hieu_luc', 'NOT_STARTED')
            ->assertJsonPath('data.dang_ky_truong.items.0.trang_thai', 'CHO_PHONG_VAN');
    }

    public function test_manual_processing_and_supplement_child_aggregate_without_giving_half_credit(): void
    {
        $this->documents(['NOT_REQUIRED']);
        $this->stage(14, 'PROCESSING');
        $this->timeline()->assertOk()->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'PROCESSING')
            ->assertJsonPath('data.items.2.phan_tram', 0)->assertJsonPath('data.tong_hop.phan_tram', 0);
        $this->stage(15, 'NEEDS_SUPPLEMENT');
        $this->timeline()->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'NEEDS_SUPPLEMENT');
    }
}
