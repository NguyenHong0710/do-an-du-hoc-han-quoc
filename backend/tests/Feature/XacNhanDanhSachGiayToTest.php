<?php

namespace Tests\Feature;

use App\Models\GhiChuHoSo;
use App\Models\LichSuGiayTo;
use App\Models\NguoiDung;
use App\Support\KhoiTaoHoSoDuHoc;
use App\Support\XuLyGiayTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DangKyTruongTestCase;
use Tests\Support\GiayToSqliteSchema;
use Tests\Support\NopTruongSqliteSchema;
use Tests\Support\ReviewDocumentFixtures;
use Tests\Support\TienDoT2SqliteSchema;
use Tests\Support\TruongSqliteSchema;

class XacNhanDanhSachGiayToTest extends DangKyTruongTestCase
{
    use ReviewDocumentFixtures;

    protected bool $submissionSchema = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Isolate legacy submission contracts; Buoc02Test covers the real approval/capacity gate.
        $this->mock(\App\Support\DieuKienNopBuoc02::class, fn ($m) => $m->shouldReceive('check')->andReturnNull()); // All connections replaced with guarded SQLite :memory:.
        Storage::fake(XuLyGiayTo::DISK);
        (require database_path('migrations/2026_09_18_000010_create_loai_giay_to_table.php'))->up();
        TruongSqliteSchema::createCheckedTable('ghi_chu_ho_so', '2026_09_18_000014_create_ghi_chu_ho_so_table.php');
        GiayToSqliteSchema::create(true);
        NopTruongSqliteSchema::create();
        foreach (['000011' => 'giai_doan_ho_so', '000013' => 'tien_do_ho_so'] as $number => $table) {
            TruongSqliteSchema::createCheckedTable($table, '2026_09_18_'.$number.'_create_'.$table.'_table.php');
        }
        TienDoT2SqliteSchema::create();
        foreach ([...KhoiTaoHoSoDuHoc::CHINH, ...KhoiTaoHoSoDuHoc::CON] as $i => $code) {
            DB::table('giai_doan_ho_so')->insert(['id' => 100 + $i, 'ma_giai_doan' => $code, 'ten_giai_doan' => $code,
                'thu_tu' => $i < 13 ? $i + 1 : $i - 12, 'giai_doan_cha_id' => $i >= 13 ? 102 : null,
                'cach_xac_dinh' => $i === 2 ? 'TU_BUOC_CON' : ($i === 13 ? 'TU_GIAY_TO' : 'THU_CONG')]);
            $this->file->tienDoHoSo()->create(['giai_doan_ho_so_id' => 100 + $i, 'trang_thai' => in_array($i, [2, 13]) ? null : 'NOT_STARTED']);
        }
        for ($i = 1; $i <= 3; $i++) {
            DB::table('loai_giay_to')->insert(['id' => $i, 'ma_loai' => 'DOC'.$i, 'ten_loai' => 'Giấy '.$i]);
            foreach ([$this->file, $this->otherFile] as $file) {
                $doc = $file->giayToHoSo()->create(['loai_giay_to_id' => $i, 'trang_thai' => 'COMPLETED', 'ghi_chu' => 'SECRET_NOTE']);
                $this->documentFile($doc);
            }
        }
    }

    private function base(): string
    {
        return '/ho-so-du-hoc/'.$this->file->id;
    }

    // The public list no longer exposes the retired confirmation workflow.
    // Retain these pre-migration safety tests against its internal compatibility service.
    private function legacyReview($file, NguoiDung $user): array
    {
        return DB::transaction(function () use ($file, $user) {
            $file=$file->fresh();
            $docs=$file->giayToHoSo()->with(['loaiGiayTo','phienBanHienTai'])->withMax('lichSu','id')->orderBy('id')->get();
            return \App\Support\XacNhanDanhSachGiayTo::review($file,$docs,$user);
        });
    }

    private function review(?NguoiDung $user = null): array
    {
        $user??=$this->admin;
        $this->api('GET', $this->base().'/giay-to?per_page=1', [], $user)
            ->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.xac_nhan_danh_sach',null);
        return $this->legacyReview($this->file,$user);
    }

    private function confirm(string $token, ?NguoiDung $user = null)
    {
        return $this->api('POST', $this->base().'/giay-to/xac-nhan-danh-sach', ['ma_ra_soat' => $token, 'da_ra_soat' => true], $user ?? $this->admin);
    }

    private function documentAction(string $action): void
    {
        $doc = $this->file->giayToHoSo()->orderBy('id')->firstOrFail();
        $this->api('PATCH', $this->base().'/giay-to/'.$doc->id.'/thao-tac',
            ['thao_tac' => $action, 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id'), 'noi_dung' => 'Nội dung cần rà soát'], $this->staff)->assertOk();
    }

    public function test_all_six_groups_and_missing_counts_cover_invisible_pages(): void
    {
        $docs = $this->file->giayToHoSo()->orderBy('id')->get();
        // Keep the first approved, make the second missing and third awaiting review.
        $docs[1]->forceFill(['trang_thai' => 'NOT_SUBMITTED', 'phien_ban_hien_tai_id' => null])->save();
        $docs[2]->update(['trang_thai' => 'PROCESSING']);
        DB::table('phien_ban_giay_to')->where('id', $docs[2]->phien_ban_hien_tai_id)
            ->update(['trang_thai_duyet' => 'CHO_DUYET', 'nguoi_duyet_id' => null, 'duyet_luc' => null]);
        foreach ([4 => 'NEEDS_SUPPLEMENT', 5 => 'NOT_REQUIRED', 6 => 'COMPLETED'] as $id => $state) {
            DB::table('loai_giay_to')->insert(['id' => $id, 'ma_loai' => 'DOC'.$id, 'ten_loai' => 'Giấy '.$id]);
            $this->file->giayToHoSo()->create(['loai_giay_to_id' => $id, 'trang_thai' => $state,
                'noi_dung_yeu_cau_bo_sung' => $state === 'NEEDS_SUPPLEMENT' ? 'Bổ sung bản rõ' : null,
                'ly_do_khong_yeu_cau' => $state === 'NOT_REQUIRED' ? 'Miễn hợp lệ' : null]);
        }
        $review = $this->review();
        $this->assertSame(['DAT' => 1, 'CHUA_NOP' => 1, 'CHO_KIEM_TRA' => 1, 'CAN_BO_SUNG' => 1, 'MIEN' => 1, 'CAN_KIEM_TRA' => 1], $review['thong_ke']);
        $this->assertSame(4, $review['so_chua_dat']);
        $this->assertCount(6, $review['items']);
        $this->assertFalse($review['can_xac_nhan']);
        $this->assertNull($review['ma_ra_soat']);
        $this->confirm(str_repeat('a', 64))->assertConflict();
    }

    public function test_legacy_confirmation_is_read_only_and_never_becomes_new_completion_implicitly(): void
    {
        $this->file->update(['chot_giay_to_luc' => now(), 'nguoi_chot_giay_to_id' => $this->admin->id]);
        $doc = $this->file->giayToHoSo()->first();
        $version = $doc->phien_ban_hien_tai_id;
        $doc->forceFill(['trang_thai' => 'NOT_SUBMITTED', 'phien_ban_hien_tai_id' => null])->save();
        $before = $this->file->fresh()->getAttributes();
        $review = $this->review();
        $this->assertSame('XAC_NHAN_CU', $review['trang_thai_ra_soat']);
        $this->assertFalse($review['da_xac_nhan']);
        $this->assertFalse($review['can_xac_nhan']);
        $this->assertSame($before, $this->file->fresh()->getAttributes());
        $doc->forceFill(['trang_thai' => 'COMPLETED', 'phien_ban_hien_tai_id' => $version])->save();
        $review = $this->review();
        $this->assertFalse($review['da_xac_nhan']);
        $this->assertTrue($review['can_xac_nhan']);
        $this->confirm($review['ma_ra_soat'])->assertOk();
        $this->assertSame('HOAN_TAT', $this->review()['trang_thai_ra_soat']);
    }

    public function test_missing_or_corrupt_file_blocks_confirmation_and_timeline_credit(): void
    {
        $token = $this->review()['ma_ra_soat'];
        $version = $this->file->giayToHoSo()->first()->phienBanHienTai;
        Storage::disk(XuLyGiayTo::DISK)->put($version->duong_dan_file, 'corrupt');
        $this->confirm($token)->assertConflict();
        $review = $this->review();
        $this->assertSame(1, $review['thong_ke']['CAN_KIEM_TRA']);
        $this->assertSame(2, $review['so_dat']);
        $this->api('GET', $this->base().'/tien-do', [], $this->student)->assertOk()
            ->assertJsonPath('data.giay_to.so_hoan_thanh', 2)->assertJsonPath('data.giay_to.phan_tram', null);
        Storage::disk(XuLyGiayTo::DISK)->delete($version->duong_dan_file);
        $this->assertFalse($this->review()['can_xac_nhan']);
    }

    public function test_replacing_approved_file_requires_review_again_even_after_new_approval(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $doc = $this->file->giayToHoSo()->first();
        $upload = UploadedFile::fake()->createWithContent('new.pdf', "%PDF-1.4\n%%EOF\n");
        $url = $this->base().'/giay-to/'.$doc->id;
        $this->api('POST', $url.'/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $upload], $this->student)->assertCreated();
        $this->assertNull($this->file->fresh()->chot_giay_to_luc);
        $this->assertSame('CAN_RA_SOAT_LAI', $this->review()['trang_thai_ra_soat']);
        $this->assertSame(1, $this->review()['thong_ke']['CHO_KIEM_TRA']);
        $this->api('PATCH', $url.'/thao-tac', ['thao_tac' => 'DUYET', 'phien_ban_cap_nhat' => $doc->lichSu()->max('id'),
            'phien_ban_giay_to_id' => $doc->fresh()->phien_ban_hien_tai_id], $this->staff)->assertOk();
        $this->assertFalse($this->review()['da_xac_nhan']);
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $this->assertTrue($this->review()['da_xac_nhan']);
    }

    public function test_all_exempt_has_own_state_and_invalid_exemption_blocks(): void
    {
        $this->file->giayToHoSo()->update(['trang_thai' => 'NOT_REQUIRED', 'ly_do_khong_yeu_cau' => 'Được miễn']);
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $review = $this->review();
        $this->assertSame('TOAN_BO_MIEN', $review['trang_thai_ra_soat']);
        $this->assertSame(0, $review['so_dat']);
        $this->assertSame(0, $review['so_chua_dat']);
        $this->file->giayToHoSo()->first()->update(['ly_do_khong_yeu_cau' => "\t"]);
        $this->assertFalse($this->review()['da_xac_nhan']);
        $this->assertSame(1, $this->review()['thong_ke']['CAN_KIEM_TRA']);
    }

    public function test_paper_receipt_does_not_invalidate_digital_review(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $doc = $this->file->giayToHoSo()->first();
        $this->api('PATCH', $this->base().'/giay-to/'.$doc->id.'/thao-tac', ['thao_tac' => 'BAN_GIAY',
            'phien_ban_cap_nhat' => 0, 'trang_thai_ban_giay' => 'DA_NHAN'], $this->staff)->assertOk();
        $this->assertTrue($this->review()['da_xac_nhan']);
    }

    public function test_document_mutation_failure_rolls_back_invalidation_and_history(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $before = $this->file->fresh()->getAttributes();
        Event::listen('eloquent.creating: '.LichSuGiayTo::class, function ($history) {
            $history->nguoi_thuc_hien_id = 999999;
        });
        try {
            $doc = $this->file->giayToHoSo()->first();
            $this->api('PATCH', $this->base().'/giay-to/'.$doc->id.'/thao-tac', ['thao_tac' => 'YEU_CAU_BO_SUNG',
                'phien_ban_cap_nhat' => 0, 'noi_dung' => 'Nộp lại'], $this->staff)->assertStatus(503);
        } finally {
            Event::forget('eloquent.creating: '.LichSuGiayTo::class);
        }
        $this->assertSame($before, $this->file->fresh()->getAttributes());
        $this->assertTrue($this->review()['da_xac_nhan']);
        $this->assertDatabaseCount('lich_su_giay_to', 0);
    }

    public function test_new_required_document_invalidates_saved_receipt_without_get_writes(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        DB::table('loai_giay_to')->insert(['id' => 4, 'ma_loai' => 'DOC4', 'ten_loai' => 'Giấy mới']);
        $this->file->giayToHoSo()->create(['loai_giay_to_id' => 4]);
        $before = $this->file->fresh()->getAttributes();
        $review = $this->review();
        $this->assertSame('CAN_RA_SOAT_LAI', $review['trang_thai_ra_soat']);
        $this->assertFalse($review['can_xac_nhan']);
        $this->assertSame(1, $review['so_chua_dat']);
        $this->assertSame($before, $this->file->fresh()->getAttributes());
    }

    public function test_changed_approval_metadata_rejects_stale_token_even_if_still_approved(): void
    {
        $token = $this->review()['ma_ra_soat'];
        $version = $this->file->giayToHoSo()->first()->phienBanHienTai;
        // Simulate a concurrent source change only in the disposable database.
        DB::table('phien_ban_giay_to')->where('id', $version->id)->update(['nguoi_duyet_id' => $this->staff->id]);
        $this->confirm($token)->assertConflict();
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        DB::table('phien_ban_giay_to')->where('id', $version->id)->update(['trang_thai_duyet' => 'TU_CHOI', 'ly_do_tu_choi' => 'Không đạt']);
        $this->assertFalse($this->review()['da_xac_nhan']);
        $this->assertSame(1, $this->review()['thong_ke']['CAN_KIEM_TRA']);
    }

    public function test_signed_confirmation_cannot_be_forged_by_an_internal_note(): void
    {
        $this->file->update(['chot_giay_to_luc' => now(), 'nguoi_chot_giay_to_id' => $this->admin->id]);
        $this->file->ghiChuHoSo()->create(['nguoi_tao_id' => $this->admin->id, 'cho_hoc_sinh_xem' => false,
            'noi_dung' => '[T3_REVIEW_V2] '.str_repeat('a', 64)]);
        $this->assertFalse($this->review()['da_xac_nhan']);
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $this->assertTrue($this->review()['da_xac_nhan']);
    }

    public function test_confirm_approved_list_uses_all_pages_and_preserves_sources(): void
    {
        $before = DB::table('tien_do_ho_so')->get()->toJson();
        $docs = DB::table('giay_to_ho_so')->get()->toJson();
        $review = $this->review();
        $this->assertCount(3, $review['items']);
        $this->confirm($review['ma_ra_soat'])->assertOk();
        $this->assertSame($this->admin->id, $this->file->fresh()->nguoi_chot_giay_to_id);
        $this->assertNotNull($this->file->fresh()->chot_giay_to_luc);
        $this->assertSame($before, DB::table('tien_do_ho_so')->get()->toJson());
        $this->assertSame($docs, DB::table('giay_to_ho_so')->get()->toJson());
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
        $this->assertDatabaseHas('ghi_chu_ho_so', ['ho_so_du_hoc_id' => $this->file->id, 'nguoi_tao_id' => $this->admin->id, 'cho_hoc_sinh_xem' => false]);
        $this->api('GET', $this->base().'/tien-do', [], $this->admin)->assertOk()
            ->assertJsonPath('data.giay_to.da_xac_nhan', true)->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'COMPLETED');
    }

    public function test_assigned_staff_can_confirm_but_student_and_outsiders_cannot(): void
    {
        $token = $this->review($this->staff)['ma_ra_soat'];
        $this->confirm($token, $this->student)->assertForbidden();
        $this->confirm($token, $this->account('STAFF'))->assertNotFound();
        $other = '/ho-so-du-hoc/'.$this->otherFile->id.'/giay-to';
        $this->api('GET', $other, [], $this->student)->assertNotFound();
        $this->api('POST', $other.'/xac-nhan-danh-sach', ['ma_ra_soat' => $token, 'da_ra_soat' => true], $this->staff)->assertNotFound();
        $this->api('POST', $this->base().'/giay-to/xac-nhan-danh-sach', ['ma_ra_soat' => $token, 'da_ra_soat' => true])->assertUnauthorized();
        $this->confirm($token, $this->staff)->assertOk();
        $this->assertSame($this->staff->id, $this->file->fresh()->nguoi_chot_giay_to_id);
    }

    public function test_dossier_detail_hides_signed_receipts_but_keeps_readable_notes(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $response = $this->api('GET', $this->base(), [], $this->admin)->assertOk()
            ->assertJsonCount(1, 'data.ghi_chu_ho_so')
            ->assertJsonPath('data.ghi_chu_ho_so.0.noi_dung', 'Hoàn tất rà soát: 3 giấy tờ bắt buộc đã đạt, 0 giấy tờ được miễn.');
        $this->assertStringNotContainsString('[T3_REVIEW_V2]', $response->getContent());
        $this->assertDatabaseCount('ghi_chu_ho_so', 2);
        $this->assertTrue($this->review()['da_xac_nhan']);
    }

    public function test_editing_general_note_preserves_t3_confirmation_and_timeline(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $detail = $this->api('GET', $this->base(), [], $this->admin)->assertOk()->json('data');
        $progress = DB::table('tien_do_ho_so')->get()->toJson();
        $this->api('PUT', $this->base(), ['ma_cap_nhat' => $detail['ma_cap_nhat'], 'ghi_chu' => 'Ghi chú mới'], $this->admin)
            ->assertOk()->assertJsonCount(2, 'data.ghi_chu_ho_so');
        $this->assertTrue($this->review()['da_xac_nhan']);
        $this->assertSame($progress, DB::table('tien_do_ho_so')->get()->toJson());
        $this->assertDatabaseCount('lich_su_giay_to', 0);
    }

    public function test_student_projection_excludes_review_token_actor_and_private_content(): void
    {
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $review = $this->review($this->student);
        $this->assertTrue($review['da_xac_nhan']);
        $this->assertFalse($review['can_xac_nhan']);
        foreach (['ma_ra_soat', 'nguoi_xac_nhan_id', 'items'] as $field) {
            $this->assertArrayNotHasKey($field, $review);
        }
        $r = $this->api('GET', $this->base().'/giay-to', [], $this->student)->assertOk();
        $this->assertStringNotContainsString('SECRET_NOTE', $r->getContent());
        $this->assertStringNotContainsString('ID giấy tờ', $r->getContent());
    }

    public function test_closed_paused_cancelled_files_cannot_be_confirmed(): void
    {
        $token = $this->review()['ma_ra_soat'];
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $status) {
            $this->file->update(['trang_thai' => $status]);
            $this->assertFalse($this->review()['can_xac_nhan']);
            $this->confirm($token)->assertConflict();
            $this->confirm($token, $this->staff)->assertNotFound();
        }
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
    }

    public function test_permissions_are_checked_again_after_review(): void
    {
        $token = $this->review($this->staff)['ma_ra_soat'];
        $this->file->update(['nhan_vien_id' => null]);
        $this->confirm($token, $this->staff)->assertNotFound();
        $this->admin->forceFill(['trang_thai' => 'BI_KHOA'])->save();
        $this->confirm($token)->assertUnauthorized();
        $this->assertNull($this->file->fresh()->chot_giay_to_luc);
    }

    public function test_duplicate_or_two_reviewers_only_create_one_confirmation(): void
    {
        $first = $this->review()['ma_ra_soat'];
        $second = $this->review($this->staff)['ma_ra_soat'];
        $this->confirm($first)->assertOk();
        $this->confirm($second, $this->staff)->assertConflict();
        $this->confirm($first)->assertConflict();
        $this->assertDatabaseCount('ghi_chu_ho_so', 2);
        $this->assertSame($this->admin->id, $this->file->fresh()->nguoi_chot_giay_to_id);
    }

    public function test_document_change_outside_visible_page_invalidates_review(): void
    {
        $token = $this->review()['ma_ra_soat'];
        $this->file->giayToHoSo()->orderByDesc('id')->first()->update(['ghi_chu' => 'Changed on another page']);
        $this->confirm($token)->assertConflict();
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
    }

    public function test_exemption_round_trip_rejects_old_token_even_in_same_second(): void
    {
        $this->freezeTime();
        $token = $this->review()['ma_ra_soat'];
        $this->documentAction('MIEN');
        $this->documentAction('BO_MIEN');
        $this->confirm($token)->assertConflict();
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $this->documentAction('MIEN');
        $this->assertNull($this->file->fresh()->chot_giay_to_luc);
        $this->assertNull($this->file->fresh()->nguoi_chot_giay_to_id);
    }

    public function test_new_or_removed_document_invalidates_review(): void
    {
        $token = $this->review()['ma_ra_soat'];
        DB::table('loai_giay_to')->insert(['id' => 4, 'ma_loai' => 'DOC4', 'ten_loai' => 'Giấy 4']);
        $new = $this->file->giayToHoSo()->create(['loai_giay_to_id' => 4]);
        $this->confirm($token)->assertConflict();
        $new->update(['trang_thai' => 'NOT_REQUIRED', 'ly_do_khong_yeu_cau' => 'Miễn']);
        $next = $this->review()['ma_ra_soat'];
        $new->delete(); // Disposable SQLite fixture only; no delete API is added.
        $this->confirm($next)->assertConflict();
    }

    public function test_empty_list_and_foreign_or_forged_tokens_are_rejected(): void
    {
        $foreign = $this->legacyReview($this->otherFile,$this->admin)['ma_ra_soat'];
        $this->confirm($foreign)->assertConflict();
        $this->confirm(str_repeat('a', 64))->assertConflict();
        $token = $this->review()['ma_ra_soat'];
        $ids = $this->file->giayToHoSo()->pluck('id');
        DB::table('giay_to_ho_so')->whereIn('id', $ids)->update(['phien_ban_hien_tai_id' => null]);
        DB::table('phien_ban_giay_to')->whereIn('giay_to_ho_so_id', $ids)->delete();
        $this->file->giayToHoSo()->delete();
        $this->api('GET', $this->base().'/giay-to', [], $this->admin)->assertOk()->assertJsonPath('data.xac_nhan_danh_sach', null);
        $this->assertFalse($this->legacyReview($this->file,$this->admin)['can_xac_nhan']);
        $this->confirm($token)->assertConflict();
    }

    public function test_required_acknowledgement_and_unexpected_fields_are_validated(): void
    {
        $data = ['ma_ra_soat' => $this->review()['ma_ra_soat'], 'da_ra_soat' => false];
        $url = $this->base().'/giay-to/xac-nhan-danh-sach';
        $this->api('POST', $url, $data, $this->admin)->assertUnprocessable();
        $this->api('POST', $url, [...$data, 'da_ra_soat' => true, 'nguoi_chot_giay_to_id' => $this->staff->id], $this->admin)->assertUnprocessable();
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
    }

    public function test_confirmed_completed_documents_can_regress_without_changing_manual_milestones(): void
    {
        $this->file->giayToHoSo()->update(['trang_thai' => 'COMPLETED']);
        $before = DB::table('tien_do_ho_so')->get()->toJson();
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $this->api('GET', $this->base().'/tien-do', [], $this->student)->assertOk()->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'COMPLETED');
        $this->documentAction('YEU_CAU_BO_SUNG');
        $this->assertNull($this->file->fresh()->chot_giay_to_luc);
        $this->assertSame('CAN_RA_SOAT_LAI', $this->review()['trang_thai_ra_soat']);
        $this->api('GET', $this->base().'/tien-do', [], $this->student)->assertOk()
            ->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'NEEDS_SUPPLEMENT')->assertJsonPath('data.items.2.trang_thai_hieu_luc', 'NEEDS_SUPPLEMENT');
        $this->assertSame($before, DB::table('tien_do_ho_so')->get()->toJson());
        $this->assertDatabaseCount('lich_su_tien_do_ho_so', 0);
    }

    public function test_all_exempt_documents_remain_not_applicable_before_and_after_confirmation(): void
    {
        $this->file->giayToHoSo()->update(['trang_thai' => 'NOT_REQUIRED', 'ly_do_khong_yeu_cau' => 'Được miễn']);
        foreach ([false, true] as $confirm) {
            if ($confirm) {
                $this->confirm($this->review()['ma_ra_soat'])->assertOk();
            }
            $this->api('GET', $this->base().'/tien-do', [], $this->admin)->assertOk()
                ->assertJsonPath('data.giay_to.trang_thai_hieu_luc', 'NOT_APPLICABLE')->assertJsonPath('data.giay_to.phan_tram', null);
        }
    }

    public function test_note_failure_rolls_back_both_confirmation_columns(): void
    {
        $token = $this->review()['ma_ra_soat'];
        $before = $this->file->fresh()->getAttributes();
        Event::listen('eloquent.creating: '.GhiChuHoSo::class, function ($note) {
            $note->nguoi_tao_id = 999999; // Real FK rejection inside the transaction.
        });
        try {
            $response = $this->confirm($token)->assertStatus(503);
            $this->assertStringNotContainsString('SQLSTATE', $response->getContent());
        } finally {
            Event::forget('eloquent.creating: '.GhiChuHoSo::class);
        }
        $this->assertSame($before, $this->file->fresh()->getAttributes());
        $this->assertDatabaseCount('ghi_chu_ho_so', 0);
    }

    public function test_registration_updates_refresh_context_without_touching_timeline_or_general_confirmation(): void
    {
        // This test covers source isolation; the real Step 03 prerequisite has its own integration suite.
        $this->mock(\App\Support\DieuKienNopSauBuoc03::class, fn ($mock) => $mock->shouldReceive('check')->andReturnNull());
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $confirmation = $this->file->fresh()->chot_giay_to_luc->toISOString();
        $before = DB::table('tien_do_ho_so')->get()->toJson();
        $id = $this->create()->assertCreated()->json('data.id');
        $registration = $this->api('GET', $this->path().'/'.$id, [], $this->admin)->assertOk()->json('data');
        $this->api('PATCH', $this->path().'/'.$id.'/ghi-nhan', ['phien_ban_cap_nhat' => $registration['phien_ban_cap_nhat'],
            'trang_thai_hien_tai' => 'CHUAN_BI', 'trang_thai' => 'DAU', 'ngay_nop' => now()->subDays(2)->format('Y-m-d\TH:i:sP'),
            'ngay_ket_qua' => now()->subDay()->format('Y-m-d\TH:i:sP'), 'noi_dung_ket_qua' => 'Đã đậu'], $this->admin)->assertOk();
        $this->api('GET', $this->base().'/tien-do', [], $this->student)->assertOk()
            ->assertJsonPath('data.dang_ky_truong.items.0.trang_thai', 'DAU')->assertJsonPath('data.dang_ky_truong.items.0.ngay_phong_van', null)
            ->assertJsonPath('data.dang_ky_truong.dang_ky_chinh_thuc_id', null);
        $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', ['dang_ky_truong_id' => $id,
            'phien_ban_lua_chon' => 0, 'chuong_trinh_hien_tai_id' => null], $this->admin)->assertOk();
        $this->api('GET', $this->base().'/tien-do', [], $this->student)->assertOk()
            ->assertJsonPath('data.dang_ky_truong.dang_ky_chinh_thuc_id', $id);
        $this->assertSame($before, DB::table('tien_do_ho_so')->get()->toJson());
        $this->assertSame($confirmation, $this->file->fresh()->chot_giay_to_luc->toISOString());
    }

    public function test_school_checklist_confirmation_does_not_confirm_general_document_list(): void
    {
        $id = $this->create()->assertCreated()->json('data.id');
        DB::table('dang_ky_truong')->where('id', $id)->update(['trang_thai' => 'DA_NOP',
            'ngay_nop' => now()->subDay(), 'chot_giay_to_luc' => now(), 'nguoi_chot_giay_to_id' => $this->admin->id]);
        $this->assertFalse($this->review()['da_xac_nhan']);
        $this->api('GET', $this->base().'/tien-do', [], $this->admin)->assertOk()
            ->assertJsonPath('data.giay_to.da_xac_nhan', false)->assertJsonPath('data.tong_hop.phan_tram', null);
        $registration = DB::table('dang_ky_truong')->get()->toJson();
        $this->confirm($this->review()['ma_ra_soat'])->assertOk();
        $this->assertSame($registration, DB::table('dang_ky_truong')->get()->toJson());
    }
}
