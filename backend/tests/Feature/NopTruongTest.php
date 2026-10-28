<?php

namespace Tests\Feature;

use App\Models\ChiTietLanNopTruong;
use App\Models\DangKyTruong;
use App\Models\LanNopHoSoTruong;
use App\Models\LichSuDangKyTruong;
use App\Models\NguoiDung;
use App\Models\PhienBanGiayTo;
use App\Models\YeuCauGiayToTruong;
use App\Support\FileGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use LogicException;
use RuntimeException;
use Tests\Support\NopTruongSqliteSchema;

// Also rerun all C1/C2 contracts against C3's expanded history/schema.
class NopTruongTest extends GiayToTruongTest
{
    protected bool $submissionSchema = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Isolate legacy submission contracts; Buoc02Test covers the real approval/capacity gate.
        $this->mock(\App\Support\DieuKienNopBuoc02::class, fn ($m) => $m->shouldReceive('check')->andReturnNull());
        NopTruongSqliteSchema::create();
        // Isolate the existing C3 checklist/snapshot contracts from the new prerequisite.
        // Buoc03Test exercises the real gate and all submission entry points without mocks.
        $this->mock(\App\Support\DieuKienNopSauBuoc03::class, function ($mock) {
            $mock->shouldReceive('completed')->andReturn(true);
            $mock->shouldReceive('check')->andReturnNull();
        });
    }

    private function submitUrl(?DangKyTruong $row = null): string
    {
        $row ??= DangKyTruong::firstOrFail();

        return $this->path($row->hoSoDuHoc).'/'.$row->id.'/lan-nop';
    }

    private function reviewSubmission(?DangKyTruong $row = null, ?NguoiDung $user = null): array
    {
        return $this->api('GET', $this->submitUrl($row).'/ra-soat', [], $user ?? $this->staff)->assertOk()->json('data');
    }

    private function ready(int $program = 1): YeuCauGiayToTruong
    {
        $doc = $this->checklist(program: $program);
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk();

        return $doc->fresh();
    }

    private function payload(?DangKyTruong $row = null): array
    {
        $review = $this->reviewSubmission($row);

        return ['loai' => $review['loai'], 'ma_ra_soat' => $review['ma_ra_soat'], 'ma_chong_trung' => (string) Str::uuid(),
            'nop_luc' => now()->format('Y-m-d\TH:i:sP'), 'xac_nhan_nop_thuc_te' => true, 'ghi_chu_noi_bo' => 'Bí mật nộp C3'];
    }

    private function submitReady(?DangKyTruong $row = null): int
    {
        return $this->api('POST', $this->submitUrl($row), $this->payload($row), $this->staff)->assertCreated()->json('data.id');
    }

    public function test_manual_result_keeps_real_c3_evidence_and_rejects_stale_history_with_same_state(): void
    {
        $this->ready();
        $this->submitReady();
        $row = DangKyTruong::firstOrFail();
        $evidence = DB::table('lan_nop_ho_so_truong')->get()->toJson();
        $details = DB::table('chi_tiet_lan_nop_truong')->get()->toJson();
        $chot = $row->only(['chot_giay_to_luc', 'nguoi_chot_giay_to_id', 'ngay_nop']);
        $payload = ['trang_thai_hien_tai' => 'DA_NOP', 'trang_thai' => 'DAU',
            'phien_ban_cap_nhat' => $row->lichSu()->max('id'),
            'ngay_ket_qua' => now()->format('Y-m-d\TH:i:sP'), 'noi_dung_ket_qua' => 'Đã đậu'];
        $review = $this->reviewSubmission($row);
        $this->api('POST', $this->submitUrl($row).'/'.$review['lan_nop_moi_nhat_id'].'/phan-hoi', [
            'ma_ra_soat' => $review['ma_ra_soat'], 'phan_hoi' => 'CHAP_NHAN',
            'phan_hoi_luc' => now()->format('Y-m-d\TH:i:sP'), 'noi_dung_phan_hoi' => 'Đã tiếp nhận', 'yeu_cau_bo_sung_ids' => [],
        ], $this->staff)->assertOk();
        $url = $this->path().'/'.$row->id.'/ghi-nhan';
        $this->api('PATCH', $url, $payload, $this->staff)->assertConflict();
        $this->api('PATCH', $url, [...$payload, 'phien_ban_cap_nhat' => $row->lichSu()->max('id')], $this->staff)->assertOk();
        $this->assertSame($evidence, DB::table('lan_nop_ho_so_truong')->get()->toJson());
        $this->assertSame($details, DB::table('chi_tiet_lan_nop_truong')->get()->toJson());
        $this->assertEquals($chot, $row->fresh()->only(['chot_giay_to_luc', 'nguoi_chot_giay_to_id', 'ngay_nop']));
        $this->assertDatabaseMissing('lich_su_dang_ky_truong', ['su_kien' => 'GHI_NHAN_NOP_THU_CONG']);
    }

    public function test_c3_empty_and_fully_waived_checklist_cannot_submit(): void
    {
        $this->create()->assertCreated();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->staff)->assertConflict();
        $doc = $this->checklist();
        $this->schoolAct($doc, 'MIEN', ['noi_dung' => 'Không áp dụng'])->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 0);
        $this->assertSame('CHUAN_BI', DangKyTruong::first()->trang_thai);
    }

    public function test_c3_missing_file_pending_rejected_paper_and_supplement_block(): void
    {
        $doc = $this->checklist();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolUpload($doc)->assertCreated();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolReview($doc, 'TU_CHOI', ['noi_dung' => 'Ảnh mờ'])->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk();
        $this->assertTrue($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolAct($doc, 'YEU_CAU_BO_SUNG', ['noi_dung' => 'Cần bản dịch'])->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->staff)->assertConflict();
    }

    public function test_c3_file_missing_or_changed_on_disk_is_rejected(): void
    {
        $doc = $this->ready();
        $data = $this->payload();
        $version = PhienBanGiayTo::findOrFail($doc->phien_ban_duoc_chon_id);
        $original = Storage::disk(FileGiayTo::DISK)->get($version->duong_dan_file);
        Storage::disk(FileGiayTo::DISK)->put($version->duong_dan_file, 'tampered');
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->api('POST', $this->submitUrl(), $data, $this->admin)->assertConflict();
        Storage::disk(FileGiayTo::DISK)->put($version->duong_dan_file, $original);
        $this->assertTrue($this->reviewSubmission()['du_dieu_kien']);
        Storage::disk(FileGiayTo::DISK)->delete($version->duong_dan_file);
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
    }

    public function test_c3_shared_old_approved_version_and_school_independence(): void
    {
        $a = $this->checklist('CHUNG');
        $b = $this->checklist('CHUNG', 2);
        $old = $this->commonFile();
        $this->commonFile(decision: ''); // A later pending version must not replace the approved selected one.
        foreach ([$a, $b] as $doc) {
            $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $old->id])->assertOk();
            $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk();
        }
        $this->schoolReview($a)->assertOk();
        $this->assertTrue($this->reviewSubmission($a->dangKyTruong)['du_dieu_kien']);
        $this->assertFalse($this->reviewSubmission($b->dangKyTruong)['du_dieu_kien']);
        $this->submitReady($a->dangKyTruong);
        $this->assertSame('CHUAN_BI', $b->dangKyTruong->fresh()->trang_thai);
        $this->assertDatabaseCount('phien_ban_giay_to', 2);
    }

    public function test_c3_common_review_and_open_c1_supplement_are_enforced(): void
    {
        $doc = $this->checklist('CHUNG');
        $version = $this->commonFile(decision: 'TU_CHOI');
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk();
        // Simulate malformed historical school approval in the isolated fixture; C3 must still inspect C1.
        DB::table('yeu_cau_giay_to_truong')->where('id', $doc->id)->update(['trang_thai' => 'COMPLETED', 'yeu_cau_ban_giay' => false]);
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $version = $this->commonFile();
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk();
        $this->schoolReview($doc)->assertOk();
        $this->assertTrue($this->reviewSubmission()['du_dieu_kien']);
        $data = $this->payload();
        $this->api('PATCH', '/ho-so-du-hoc/'.$this->file->id.'/giay-to/'.$this->doc->id.'/thao-tac', [
            'thao_tac' => 'YEU_CAU_BO_SUNG', 'phien_ban_cap_nhat' => (int) $this->doc->lichSu()->max('id'), 'noi_dung' => 'Cần xác minh lại'], $this->staff)->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->api('POST', $this->submitUrl(), $data, $this->staff)->assertConflict();
    }

    public function test_c3_wrong_owner_not_disclosed_or_submitted(): void
    {
        $doc = $this->ready();
        $foreign = $this->commonFile($this->otherFile->giayToHoSo()->first());
        DB::table('yeu_cau_giay_to_truong')->where('id', $doc->id)->update(['phien_ban_duoc_chon_id' => $foreign->id]);
        $review = $this->reviewSubmission(user: $this->student);
        $this->assertFalse($review['du_dieu_kien']);
        $this->assertArrayNotHasKey('snapshots', $review);
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->admin)->assertConflict();
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 0);
    }

    public function test_c3_first_submission_atomic_snapshot_confirmation_and_idempotency(): void
    {
        $this->ready();
        $data = $this->payload();
        $timeline = DB::table('tien_do_ho_so')->get()->toJson();
        $file = $this->file->fresh()->getAttributes();
        $this->api('POST', $this->submitUrl(), array_replace($data, ['xac_nhan_nop_thuc_te' => false]), $this->staff)->assertUnprocessable();
        $this->api('POST', $this->submitUrl(), $data + ['trang_thai' => 'DAU'], $this->staff)->assertUnprocessable();
        $response = $this->api('POST', $this->submitUrl(), $data, $this->staff)->assertCreated();
        $this->api('POST', $this->submitUrl(), $data, $this->staff)->assertOk()->assertJsonPath('da_ghi_nhan_truoc', true)->assertJsonPath('data.id', $response->json('data.id'));
        $this->api('POST', $this->submitUrl(), array_replace($data, ['ghi_chu_noi_bo' => 'Changed']), $this->staff)->assertConflict();
        $this->api('POST', $this->submitUrl(), array_replace($data, ['ma_chong_trung' => (string) Str::uuid()]), $this->staff)->assertConflict();
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 1);
        $this->assertDatabaseCount('chi_tiet_lan_nop_truong', 1);
        $registration = DangKyTruong::first();
        $this->assertSame('DA_NOP', $registration->trang_thai);
        $this->assertSame($this->staff->id, $registration->nguoi_chot_giay_to_id);
        $this->assertDatabaseHas('lich_su_dang_ky_truong', ['su_kien' => 'NOP_LAN_DAU', 'trang_thai_truoc' => 'CHUAN_BI', 'trang_thai_sau' => 'DA_NOP']);
        $this->assertSame($file, $this->file->fresh()->getAttributes());
        $this->assertSame($timeline, DB::table('tien_do_ho_so')->get()->toJson());
    }

    public function test_c3_stale_checklist_and_lost_assignment_rejected(): void
    {
        $doc = $this->ready();
        $data = $this->payload();
        $this->schoolAct($doc, 'YEU_CAU_BO_SUNG', ['noi_dung' => 'Bổ sung'])->assertOk();
        $this->api('POST', $this->submitUrl(), $data, $this->staff)->assertConflict();
        $this->file->update(['nhan_vien_id' => null]);
        $this->api('POST', $this->submitUrl(), $data, $this->staff)->assertNotFound();
        $this->api('GET', $this->submitUrl().'/ra-soat', [], $this->staff)->assertNotFound();
        $this->api('POST', $this->submitUrl(), $data, $this->student)->assertForbidden();
    }

    public function test_c3_closed_paused_cancelled_read_only_and_cross_scope(): void
    {
        $this->ready();
        $data = $this->payload();
        $url = $this->submitUrl();
        $stranger = $this->otherFile->hocSinh->nguoiDung;
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $state) {
            $this->file->update(['trang_thai' => $state]);
            $this->api('POST', $url, $data, $this->admin)->assertConflict();
            $this->api('GET', $url.'/ra-soat', [], $this->student)->assertOk()->assertJsonPath('data.du_dieu_kien', false);
        }
        $this->api('GET', $url, [], $stranger)->assertNotFound();
        $this->api('GET', $url.'/ra-soat', [], $stranger)->assertNotFound();
        $this->api('POST', $url, $data)->assertUnauthorized();
    }

    public function test_c3_snapshot_and_historical_file_survive_checklist_and_version_changes(): void
    {
        $doc = $this->ready();
        $id = $this->submitReady();
        $url = $this->submitUrl().'/'.$id;
        $before = $this->api('GET', $url, [], $this->student)->assertOk()->json('data');
        $version = $doc->phien_ban_duoc_chon_id;
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $newVersion = $doc->fresh()->phien_ban_duoc_chon_id;
        $this->api('PUT', $this->schoolUrl($doc), array_replace($this->fields(), ['ten_yeu_cau' => 'Tên yêu cầu mới', 'mo_ta' => 'Nội dung mới sau lần nộp', 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id')]), $this->staff)->assertOk();
        $after = $this->api('GET', $url, [], $this->student)->assertOk()->json('data');
        $this->assertSame($before, $after);
        $this->api('GET', $url.'/phien-ban/'.$version.'/file', [], $this->student)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        foreach (['ghi_chu_noi_bo', 'hash_request', 'hash_noi_dung', 'ma_chong_trung', 'nguoi_xac_nhan_id'] as $key) {
            $this->assertArrayNotHasKey($key, $after);
        }
        $json = json_encode($after);
        foreach (['Bí mật', 'duong_dan_file', 'disk', 'sha256'] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $this->api('GET', $url.'/phien-ban/'.$newVersion.'/file', [], $this->student)->assertNotFound();
    }

    public function test_c3_supplement_preserves_interview_result_and_official_choice(): void
    {
        $doc = $this->ready();
        $this->submitReady();
        $row = DangKyTruong::first();
        $this->api('PATCH', $this->path().'/'.$row->id.'/ket-qua', ['trang_thai_hien_tai' => 'DA_NOP', 'trang_thai' => 'CHO_PHONG_VAN', 'ngay_phong_van' => now()->format('Y-m-d\TH:i:sP')], $this->staff)->assertOk();
        $interview = $row->fresh()->getAttributes();
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $this->submitReady();
        $this->assertSame($interview, $row->fresh()->getAttributes());
        $this->api('PATCH', $this->path().'/'.$row->id.'/ket-qua', ['trang_thai_hien_tai' => 'CHO_PHONG_VAN', 'trang_thai' => 'DAU', 'ngay_ket_qua' => now()->format('Y-m-d\TH:i:sP'), 'noi_dung_ket_qua' => 'Đậu'], $this->staff)->assertOk();
        $choice = $this->api('GET', $this->path().'/lua-chon-chinh-thuc', [], $this->admin)->assertOk()->json('data');
        $this->api('PATCH', $this->path().'/lua-chon-chinh-thuc', ['dang_ky_truong_id' => $row->id, 'phien_ban_lua_chon' => $choice['phien_ban_lua_chon'], 'chuong_trinh_hien_tai_id' => $choice['chuong_trinh_hien_tai_id'], 'ly_do' => null], $this->admin)->assertOk();
        $before = $row->fresh()->getAttributes();
        $official = $this->file->fresh()->getAttributes();
        $choiceHistory = DB::table('lich_su_chon_truong')->get()->toJson();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $this->submitReady();
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame($official, $this->file->fresh()->getAttributes());
        $this->assertDatabaseHas('lan_nop_ho_so_truong', ['so_lan_nop' => 3, 'loai' => 'BO_SUNG']);
        $this->assertSame($choiceHistory, DB::table('lich_su_chon_truong')->get()->toJson());
        $this->assertDatabaseHas('lich_su_dang_ky_truong', ['su_kien' => 'NOP_BO_SUNG', 'trang_thai_truoc' => 'DAU', 'trang_thai_sau' => 'DAU']);
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->staff)->assertConflict();
    }

    public function test_c3_school_feedback_separate_from_internal_review_and_keeps_history(): void
    {
        $doc = $this->ready();
        $id = $this->submitReady();
        $row = DangKyTruong::first();
        $before = $row->getAttributes();
        $feedback = ['ma_ra_soat' => $this->reviewSubmission()['ma_ra_soat'], 'phan_hoi' => 'YEU_CAU_BO_SUNG', 'phan_hoi_luc' => now()->format('Y-m-d\TH:i:sP'),
            'noi_dung_phan_hoi' => 'Trường cần bản dịch mới', 'ghi_chu_noi_bo' => 'Bí mật phản hồi', 'yeu_cau_bo_sung_ids' => [$doc->id]];
        $url = $this->submitUrl().'/'.$id.'/phan-hoi';
        $this->api('POST', $url, $feedback, $this->student)->assertForbidden();
        $this->api('POST', $url, $feedback, $this->staff)->assertOk();
        $this->api('POST', $url, $feedback, $this->staff)->assertConflict();
        $this->assertSame($before, $row->fresh()->getAttributes());
        $this->assertSame('NEEDS_SUPPLEMENT', $doc->fresh()->trang_thai);
        $this->assertSame('CHAP_NHAN', PhienBanGiayTo::find($doc->phien_ban_duoc_chon_id)->trang_thai_duyet);
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $result = $this->api('GET', $url, [], $this->student)->assertOk()->json('data.items.0');
        $this->assertSame('Trường cần bản dịch mới', $result['noi_dung_phan_hoi']);
        $this->assertArrayNotHasKey('ly_do', $result);
        $this->assertArrayNotHasKey('nguoi_thuc_hien_id', $result);
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $this->submitReady();
        $this->api('POST', $url, array_replace($feedback, ['ma_ra_soat' => $this->reviewSubmission()['ma_ra_soat']]), $this->staff)->assertConflict();
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 2);
        $this->assertDatabaseCount('chi_tiet_lan_nop_truong', 2);
    }

    public function test_c3_feedback_cross_request_rolls_back_and_acceptance_does_not_approve(): void
    {
        $doc = $this->ready();
        $id = $this->submitReady();
        $other = $this->checklist(program: 2);
        $feedback = ['ma_ra_soat' => $this->reviewSubmission()['ma_ra_soat'], 'phan_hoi' => 'TU_CHOI', 'phan_hoi_luc' => now()->format('Y-m-d\TH:i:sP'), 'noi_dung_phan_hoi' => 'Cần bổ sung', 'yeu_cau_bo_sung_ids' => [$doc->id, $other->id]];
        $this->api('POST', $this->submitUrl().'/'.$id.'/phan-hoi', $feedback, $this->staff)->assertNotFound();
        $this->assertSame('COMPLETED', $doc->fresh()->trang_thai);
        $this->schoolAct($doc, 'YEU_CAU_BO_SUNG', ['noi_dung' => 'Nội bộ cần bản mới'])->assertOk();
        $feedback = array_replace($feedback, ['ma_ra_soat' => $this->reviewSubmission()['ma_ra_soat'], 'phan_hoi' => 'CHAP_NHAN', 'yeu_cau_bo_sung_ids' => []]);
        $this->api('POST', $this->submitUrl().'/'.$id.'/phan-hoi', $feedback, $this->staff)->assertOk();
        $this->assertSame('NEEDS_SUPPLEMENT', $doc->fresh()->trang_thai);
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
    }

    public function test_c3_transaction_failure_leaves_no_partial_submission(): void
    {
        $this->ready();
        $data = $this->payload();
        $before = DangKyTruong::first()->getAttributes();
        ChiTietLanNopTruong::creating(fn () => throw new RuntimeException('Simulated snapshot write failure'));
        try {
            $this->api('POST', $this->submitUrl(), $data, $this->staff)->assertStatus(500);
        } finally {
            ChiTietLanNopTruong::flushEventListeners();
        }
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 0);
        $this->assertDatabaseCount('chi_tiet_lan_nop_truong', 0);
        $this->assertSame($before, DangKyTruong::first()->getAttributes());
        $this->assertDatabaseMissing('lich_su_dang_ky_truong', ['su_kien' => 'NOP_LAN_DAU']);
    }

    public function test_c3_immutable_models_and_database_constraints(): void
    {
        $this->ready();
        $id = $this->submitReady();
        foreach ([LanNopHoSoTruong::find($id), ChiTietLanNopTruong::first(), LichSuDangKyTruong::where('su_kien', 'NOP_LAN_DAU')->first()] as $model) {
            try {
                $model->delete();
                $this->fail('History must not be deleted');
            } catch (LogicException $exception) {
                $this->assertNotEmpty($exception->getMessage());
            }
        }
        $row = LanNopHoSoTruong::find($id)->getAttributes();
        unset($row['id']);
        try {
            DB::table('lan_nop_ho_so_truong')->insert($row);
            $this->fail('Duplicate submission');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('UNIQUE', $exception->getMessage());
        }
        try {
            DB::table('lich_su_dang_ky_truong')->insert(['dang_ky_truong_id' => DangKyTruong::first()->id, 'su_kien' => 'NOP_BO_SUNG', 'trang_thai_truoc' => 'DAU', 'trang_thai_sau' => 'CHUAN_BI', 'nguoi_thuc_hien_id' => $this->staff->id, 'lan_nop_id' => $id]);
            $this->fail('Invalid history transition');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('CHECK', $exception->getMessage());
        }
        $this->expectException(RuntimeException::class);
        (require database_path('migrations/2026_10_11_000007_create_lan_nop_ho_so_truong_table.php'))->down();
    }

    public function test_c3_internal_note_or_reassessment_without_content_change_cannot_resubmit(): void
    {
        $doc = $this->checklist('CHUNG');
        $version = $this->commonFile();
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk();
        $this->schoolReview($doc)->assertOk();
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk();
        $this->submitReady();
        $this->api('PUT', $this->schoolUrl($doc), array_replace($this->fields(), ['ghi_chu_noi_bo' => 'Ghi chú khác', 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id')]), $this->staff)->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->schoolAct($doc, 'YEU_CAU_BO_SUNG', ['noi_dung' => 'Kiểm tra lại'])->assertOk();
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id, 'noi_dung' => 'Vẫn đúng bản đã gửi'])->assertOk();
        $this->schoolReview($doc)->assertOk();
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->admin)->assertConflict();
    }

    public function test_c3_waived_item_snapshotted_without_claiming_a_file_was_submitted(): void
    {
        $this->ready();
        $registration = DangKyTruong::first();
        $waived = $this->api('POST', $this->base($registration), $this->fields('OPTIONAL') + ['nguon_tai_lieu' => 'RIENG'], $this->staff)->assertCreated()->json('data.id');
        $doc = YeuCauGiayToTruong::findOrFail($waived);
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolAct($doc, 'MIEN', ['noi_dung' => 'Trường miễn mục này'])->assertOk();
        $this->assertTrue($this->reviewSubmission()['du_dieu_kien']);
        $this->submitReady();
        $detail = ChiTietLanNopTruong::where('yeu_cau_giay_to_truong_id', $waived)->firstOrFail();
        $this->assertSame('NOT_REQUIRED', $detail->trang_thai);
        $this->assertNull($detail->phien_ban_giay_to_id);
        $this->assertSame('Trường miễn mục này', $detail->snapshot['ly_do_khong_yeu_cau']);
        $this->assertNull($detail->snapshot['phien_ban']);
    }

    public function test_c3_dates_legacy_submission_and_terminal_result_do_not_bypass_rules(): void
    {
        $doc = $this->ready();
        $preparing = DangKyTruong::first();
        $preparing->update(['ngay_phong_van' => now()]);
        $this->assertFalse($this->reviewSubmission()['du_dieu_kien']);
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->staff)->assertConflict();
        $preparing->update(['ngay_phong_van' => null]);
        $data = $this->payload();
        foreach ([now()->addDay(), now()->subYear()] as $date) {
            $this->api('POST', $this->submitUrl(), array_replace($data, ['nop_luc' => $date->format('Y-m-d\TH:i:sP')]), $this->staff)->assertUnprocessable();
        }
        $this->submitReady();
        $row = DangKyTruong::first();
        $this->api('PATCH', $this->path().'/'.$row->id.'/ket-qua', ['trang_thai_hien_tai' => 'DA_NOP', 'trang_thai' => 'TRUOT', 'ngay_ket_qua' => now()->format('Y-m-d\TH:i:sP'), 'noi_dung_ket_qua' => 'Trượt'], $this->staff)->assertOk();
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc)->assertOk();
        $this->api('POST', $this->submitUrl(), $this->payload(), $this->staff)->assertConflict();
        $legacy = DangKyTruong::findOrFail($this->create(2)->assertCreated()->json('data.id'));
        $legacy->update(['trang_thai' => 'DA_NOP', 'ngay_nop' => now()->subDay()]);
        $this->assertFalse($this->reviewSubmission($legacy)['du_dieu_kien']);
        $this->api('POST', $this->submitUrl($legacy), $this->payload($legacy), $this->staff)->assertConflict();
    }

    public function test_c3_snapshot_foreign_keys_reject_cross_registration_and_history_missing_previous_state(): void
    {
        $doc = $this->ready();
        $id = $this->submitReady();
        $other = $this->checklist(program: 2);
        $row = ChiTietLanNopTruong::first()->getAttributes();
        unset($row['id']);
        $row['yeu_cau_giay_to_truong_id'] = $other->id;
        try {
            DB::table('chi_tiet_lan_nop_truong')->insert($row);
            $this->fail('Cross-registration snapshot');
        } catch (QueryException $e) {
            $this->assertStringContainsString('FOREIGN KEY', $e->getMessage());
        }
        try {
            DB::table('lich_su_dang_ky_truong')->insert(['dang_ky_truong_id' => $doc->dang_ky_truong_id, 'su_kien' => 'NOP_BO_SUNG', 'trang_thai_truoc' => null, 'trang_thai_sau' => 'DA_NOP', 'lan_nop_id' => $id, 'nguoi_thuc_hien_id' => $this->staff->id]);
            $this->fail('Null previous status bypass');
        } catch (QueryException $e) {
            $this->assertStringContainsString('CHECK', $e->getMessage());
        }
        $this->api('GET', $this->submitUrl($other->dangKyTruong).'/'.$id, [], $this->student)->assertNotFound();
        $this->api('GET', $this->submitUrl().'/'.$id, [], $this->otherFile->hocSinh->nguoiDung)->assertNotFound();
    }
}
