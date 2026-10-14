<?php

namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\GiayToHoSo;
use App\Models\LichSuYeuCauGiayTo;
use App\Models\NguoiDung;
use App\Models\PhienBanGiayTo;
use App\Models\YeuCauGiayToTruong;
use App\Support\FileGiayTo;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use LogicException;
use RuntimeException;

// Re-run the complete C1 contract against the extended C2 schema as well.
class GiayToTruongTest extends GiayToHoSoTest
{
    protected bool $schoolSchema = true;

    protected function base(?DangKyTruong $registration = null): string
    {
        $registration ??= DangKyTruong::firstOrFail();

        return '/ho-so-du-hoc/'.$registration->ho_so_du_hoc_id.'/dang-ky-truong/'.$registration->id.'/giay-to';
    }

    protected function checklist(string $source = 'RIENG', int $program = 1, string $code = 'PASSPORT'): YeuCauGiayToTruong
    {
        $registration = DangKyTruong::where('chuong_trinh_truong_id', $program)->first();
        if (! $registration) {
            $registration = DangKyTruong::findOrFail($this->create($program)->assertCreated()->json('data.id'));
        }
        $r = $this->api('POST', $this->base($registration), $this->fields($code) + ['nguon_tai_lieu' => $source]
            + ($source === 'CHUNG' ? ['loai_giay_to_id' => 1] : []), $this->staff)->assertCreated();

        return YeuCauGiayToTruong::findOrFail($r->json('data.id'));
    }

    protected function fields(string $code = 'PASSPORT'): array
    {
        return ['ma_yeu_cau' => $code, 'ten_yeu_cau' => 'Hộ chiếu', 'mo_ta' => 'Scan rõ nét', 'yeu_cau_ban_giay' => true, 'ghi_chu_noi_bo' => 'Bí mật C2'];
    }

    protected function schoolUrl(YeuCauGiayToTruong $doc): string
    {
        return $this->base($doc->dangKyTruong).'/'.$doc->id;
    }

    protected function schoolAct(YeuCauGiayToTruong $doc, string $action, array $extra = [], ?NguoiDung $user = null): TestResponse
    {
        return $this->api('PATCH', $this->schoolUrl($doc).'/thao-tac', array_replace(['thao_tac' => $action,
            'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id')], $extra), $user ?? $this->staff);
    }

    protected function schoolUpload(YeuCauGiayToTruong $doc, ?NguoiDung $user = null, ?UploadedFile $file = null, ?int $revision = null): TestResponse
    {
        return $this->api('POST', $this->schoolUrl($doc).'/phien-ban', ['file' => $file ?? $this->image(),
            'phien_ban_cap_nhat' => $revision ?? (int) $doc->lichSu()->max('id')], $user ?? $this->student);
    }

    protected function schoolReview(YeuCauGiayToTruong $doc, string $action = 'DUYET', array $extra = []): TestResponse
    {
        return $this->schoolAct($doc, $action, ['phien_ban_giay_to_id' => $doc->fresh()->phien_ban_duoc_chon_id, ...$extra]);
    }

    protected function commonFile(?GiayToHoSo $doc = null, string $decision = 'DUYET'): PhienBanGiayTo
    {
        $doc ??= $this->doc;
        $base = '/ho-so-du-hoc/'.$doc->ho_so_du_hoc_id.'/giay-to/'.$doc->id;
        $r = $this->api('POST', $base.'/phien-ban', ['file' => $this->image(), 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id')], $this->admin)->assertCreated();
        $version = $r->json('data.phien_ban_hien_tai.id');
        if ($decision) {
            $this->api('PATCH', $base.'/thao-tac', ['thao_tac' => $decision, 'phien_ban_giay_to_id' => $version,
                'phien_ban_cap_nhat' => $r->json('data.phien_ban_cap_nhat'), 'noi_dung' => 'Kết quả chung'], $this->admin)->assertOk();
        }

        return PhienBanGiayTo::findOrFail($version);
    }

    public function test_checklist_create_duplicate_empty_list_and_strict_fields(): void
    {
        $registration = DangKyTruong::findOrFail($this->create()->assertCreated()->json('data.id'));
        $this->api('GET', $this->base(), [], $this->student)->assertOk()->assertJsonPath('data.co_yeu_cau', false);
        $doc = $this->checklist();
        $this->api('POST', $this->base(), $this->fields('passport') + ['nguon_tai_lieu' => 'RIENG'], $this->admin)->assertConflict();
        $this->api('POST', $this->base(), $this->fields('NEW') + ['nguon_tai_lieu' => 'RIENG', 'trang_thai' => 'COMPLETED'], $this->admin)->assertUnprocessable();
        $this->api('POST', $this->base(), $this->fields('NEW') + ['nguon_tai_lieu' => 'CHUNG', 'loai_giay_to_id' => 999], $this->admin)->assertUnprocessable();
        $this->api('POST', $this->base(), $this->fields('NEW') + ['nguon_tai_lieu' => 'RIENG'], $this->student)->assertForbidden();
        $this->assertSame('NOT_SUBMITTED', $doc->trang_thai);
        $this->schoolAct($doc, 'DA_NOP')->assertUnprocessable();
        $this->assertSame('CHUAN_BI', $registration->fresh()->trang_thai);
        $this->checklist(program: 2); // Same code is valid in another registration.
        $this->assertDatabaseCount('yeu_cau_giay_to_truong', 2);
    }

    public function test_schools_evaluate_shared_file_independently_without_copying(): void
    {
        $a = $this->checklist('CHUNG');
        $b = $this->checklist('CHUNG', 2);
        $version = $this->commonFile();
        $before = [DB::table('dang_ky_truong')->get()->toJson(), DB::table('lich_su_dang_ky_truong')->get()->toJson(), DB::table('ho_so_du_hoc')->get()->toJson()];
        foreach ([$a, $b] as $doc) {
            $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk()->assertJsonPath('data.trang_thai', 'SUBMITTED');
        }
        $this->schoolReview($a)->assertOk();
        $this->assertSame('SUBMITTED', $b->fresh()->trang_thai);
        $this->schoolReview($b, 'TU_CHOI', ['noi_dung' => 'Trường B cần dịch thuật'])->assertOk();
        $this->assertSame('COMPLETED', $a->fresh()->trang_thai);
        $this->assertSame('CHAP_NHAN', $version->fresh()->trang_thai_duyet);
        $this->assertDatabaseCount('phien_ban_giay_to', 1);
        $this->assertCount(1, Storage::disk(FileGiayTo::DISK)->allFiles());
        $this->assertSame($before, [DB::table('dang_ky_truong')->get()->toJson(), DB::table('lich_su_dang_ky_truong')->get()->toJson(), DB::table('ho_so_du_hoc')->get()->toJson()]);
        $this->assertDatabaseCount('lich_su_chon_truong', 0);
    }

    public function test_rejected_or_pending_common_file_cannot_be_accepted_by_school(): void
    {
        $doc = $this->checklist('CHUNG');
        foreach (['', 'TU_CHOI'] as $decision) {
            $version = $this->commonFile(decision: $decision);
            $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk();
            $this->schoolReview($doc)->assertConflict();
        }
        $this->assertSame('SUBMITTED', $doc->fresh()->trang_thai);
    }

    public function test_select_older_version_and_switch_resets_school_result_only(): void
    {
        $doc = $this->checklist('CHUNG');
        $old = $this->commonFile();
        $new = $this->commonFile();
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $old->id])->assertOk();
        $this->schoolReview($doc)->assertOk();
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $new->id])->assertOk()->assertJsonPath('data.trang_thai', 'SUBMITTED');
        $this->api('GET', $this->schoolUrl($doc).'/phien-ban/'.$old->id.'/file', [], $this->student)->assertOk()->streamedContent();
        $this->assertSame('CHAP_NHAN', $old->fresh()->trang_thai_duyet);
        $this->assertSame($new->id, $this->doc->fresh()->phien_ban_hien_tai_id);
        $this->assertSame(['TAO', 'CHON_PHIEN_BAN', 'DUYET', 'CHON_PHIEN_BAN'], $doc->lichSu()->orderBy('id')->pluck('su_kien')->all());
    }

    public function test_no_cross_file_type_registration_or_version_access(): void
    {
        $doc = $this->checklist('CHUNG');
        $other = $this->commonFile($this->otherFile->giayToHoSo()->first());
        $wrongType = $this->commonFile($this->file->giayToHoSo()->where('loai_giay_to_id', 2)->first());
        foreach ([$other, $wrongType] as $v) {
            $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $v->id])->assertNotFound();
            $this->api('GET', $this->schoolUrl($doc).'/phien-ban/'.$v->id.'/file', [], $this->student)->assertNotFound();
        }
        $otherRegistration = DangKyTruong::findOrFail($this->create(file: $this->otherFile)->assertCreated()->json('data.id'));
        foreach ([$this->student, $this->staff] as $user) {
            $this->api('GET', $this->base($otherRegistration), [], $user)->assertNotFound();
            $this->api('POST', $this->base($otherRegistration), $this->fields() + ['nguon_tai_lieu' => 'RIENG'], $user)->assertStatus($user->role === 'STUDENT' ? 403 : 404);
        }
        $this->api('GET', $this->base($otherRegistration).'/'.$doc->id, [], $this->admin)->assertNotFound();
        $this->api('GET', $this->schoolUrl($doc).'/phien-ban-chung', [], $this->student)->assertForbidden();
        $this->file->update(['nhan_vien_id' => null]);
        foreach (['', '/lich-su', '/phien-ban', '/phien-ban-chung'] as $suffix) {
            $this->api('GET', $this->schoolUrl($doc).$suffix, [], $this->staff)->assertNotFound();
        }
        $this->schoolAct($doc, 'MIEN', ['noi_dung' => 'Không cần'])->assertNotFound();
    }

    public function test_private_upload_is_owned_by_request_not_common_document(): void
    {
        $doc = $this->checklist();
        $this->schoolUpload($doc)->assertCreated();
        $old = PhienBanGiayTo::firstOrFail();
        $this->assertNull($old->giay_to_ho_so_id);
        $this->assertSame($doc->id, $old->yeu_cau_giay_to_truong_id);
        $bytes = Storage::disk(FileGiayTo::DISK)->get($old->duong_dan_file);
        $this->schoolReview($doc, 'TU_CHOI', ['noi_dung' => 'Mờ'])->assertOk();
        $this->schoolUpload($doc, $this->staff)->assertCreated()->assertJsonPath('data.phien_ban_duoc_chon.so_phien_ban', 2);
        $this->schoolReview($doc)->assertOk();
        $this->assertSame($bytes, $this->api('GET', $this->schoolUrl($doc).'/phien-ban/'.$old->id.'/file', [], $this->student)->assertOk()->streamedContent());
        $this->assertSame('TU_CHOI', $old->fresh()->trang_thai_duyet);
        $this->assertSame('NOT_SUBMITTED', $this->doc->fresh()->trang_thai);
        $this->assertSame(0, $this->doc->phienBan()->count());
        $this->api('GET', '/ho-so-du-hoc/'.$this->file->id.'/giay-to/'.$this->doc->id.'/phien-ban/'.$old->id.'/file', [], $this->student)->assertNotFound();
        $another = $this->checklist(program: 2);
        $this->api('GET', $this->schoolUrl($another).'/phien-ban/'.$old->id.'/file', [], $this->student)->assertNotFound();
        $this->schoolAct($another, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $old->id])->assertConflict();
        $this->assertDatabaseCount('giay_to_ho_so', 20);
        $this->assertDatabaseCount('tien_do_ho_so', 36);
    }

    public function test_checklist_upload_reuses_c1_validation_and_private_headers(): void
    {
        $doc = $this->checklist();
        foreach ([$this->image('scan.JPG'), $this->image('scan.jpeg'), $this->image(), UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\n%%EOF")] as $file) {
            $this->schoolUpload($doc, file: $file)->assertCreated();
        }
        foreach (['svg', 'html', 'exe', 'zip'] as $ext) {
            $this->schoolUpload($doc, file: UploadedFile::fake()->createWithContent('bad.'.$ext, '<html>not image</html>'))->assertUnprocessable();
        }
        $this->schoolUpload($doc, file: UploadedFile::fake()->createWithContent('bad.pdf', "%PDF-1.4\n".str_repeat('x', 10485760)))->assertUnprocessable();
        $this->schoolUpload($doc, file: $this->image('wide.png', 6001))->assertUnprocessable();
        $url = $this->schoolUrl($doc).'/phien-ban/'.$doc->fresh()->phien_ban_duoc_chon_id.'/file';
        $this->api('GET', $url)->assertUnauthorized();
        $r = $this->api('GET', $url.'?xem=1', [], $this->student)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        $this->assertNotEmpty($r->streamedContent());
        $this->assertDatabaseCount('phien_ban_giay_to', 4);
    }

    public function test_stale_checklist_upload_review_and_edit_are_rejected(): void
    {
        $doc = $this->checklist();
        $this->schoolUpload($doc)->assertCreated();
        $revision = $this->api('GET', $this->schoolUrl($doc), [], $this->student)->assertOk()->json('data.phien_ban_cap_nhat');
        $old = $doc->fresh()->phien_ban_duoc_chon_id;
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc, extra: ['phien_ban_giay_to_id' => $old])->assertConflict();
        $this->schoolReview($doc, extra: ['phien_ban_cap_nhat' => $revision])->assertConflict();
        $this->schoolUpload($doc, revision: $revision)->assertConflict();
        $this->api('PUT', $this->schoolUrl($doc), $this->fields() + ['phien_ban_cap_nhat' => $revision], $this->staff)->assertConflict();
        $this->assertCount(2, Storage::disk(FileGiayTo::DISK)->allFiles());
        $this->assertDatabaseCount('lich_su_yeu_cau_giay_to', 3);
    }

    public function test_closed_paused_cancelled_checklist_is_read_only(): void
    {
        $doc = $this->checklist();
        $this->schoolUpload($doc)->assertCreated();
        foreach (['TAM_DUNG', 'DA_DONG', 'DA_HUY'] as $state) {
            $this->file->update(['trang_thai' => $state]);
            foreach ([$this->admin, $this->student] as $user) {
                $this->api('GET', $this->schoolUrl($doc), [], $user)->assertOk();
                $this->schoolUpload($doc, $user)->assertConflict();
            }
            $this->schoolAct($doc, 'MIEN', ['noi_dung' => 'x'], $this->admin)->assertConflict();
            $this->api('GET', $this->schoolUrl($doc), [], $this->staff)->assertNotFound();
            $this->api('PUT', $this->schoolUrl($doc), $this->fields() + ['phien_ban_cap_nhat' => 2], $this->admin)->assertConflict();
        }
    }

    public function test_paper_independent_exemption_supplement_and_metadata_history(): void
    {
        $doc = $this->checklist();
        $this->schoolAct($doc, 'YEU_CAU_BO_SUNG', ['noi_dung' => 'Cần đơn ký tên'])->assertOk();
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk()->assertJsonPath('data.trang_thai', 'NEEDS_SUPPLEMENT');
        $this->schoolUpload($doc)->assertCreated()->assertJsonPath('data.trang_thai_ban_giay', 'DA_NHAN');
        $this->schoolReview($doc)->assertOk();
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'CHUA_NHAN'])->assertUnprocessable();
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'CHUA_NHAN', 'noi_dung' => 'Ghi nhầm'])->assertOk()->assertJsonPath('data.trang_thai', 'COMPLETED');
        $this->schoolAct($doc, 'MIEN', ['noi_dung' => 'Không áp dụng'])->assertOk();
        $this->schoolUpload($doc)->assertConflict();
        $this->schoolAct($doc, 'BO_MIEN', ['noi_dung' => 'Cần đơn mới'])->assertOk()->assertJsonPath('data.trang_thai', 'NEEDS_SUPPLEMENT');
        $this->schoolReview($doc)->assertConflict();
        $data = array_replace($this->fields(), ['ten_yeu_cau' => 'Đơn mới', 'yeu_cau_ban_giay' => false, 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id')]);
        $this->api('PUT', $this->schoolUrl($doc), $data, $this->admin)->assertOk()->assertJsonPath('data.phien_ban_duoc_chon', null)->assertJsonPath('data.trang_thai', 'NOT_SUBMITTED');
        $event = $doc->lichSu()->latest('id')->first();
        $this->assertSame('Hộ chiếu', $event->truoc['ten_yeu_cau']);
        $this->assertSame('Đơn mới', $event->sau['ten_yeu_cau']);
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertConflict();
        $this->assertDatabaseCount('phien_ban_giay_to', 1);
    }

    public function test_student_has_no_internal_notes_or_write_privileges_and_history_is_append_only(): void
    {
        $doc = $this->checklist();
        $this->schoolUpload($doc)->assertCreated();
        $this->schoolReview($doc, 'TU_CHOI', ['noi_dung' => 'Ảnh mờ', 'ghi_chu_noi_bo' => 'Bí mật xử lý'])->assertOk();
        foreach ([$this->base(), $this->schoolUrl($doc), $this->schoolUrl($doc).'/lich-su', $this->schoolUrl($doc).'/phien-ban'] as $url) {
            $r = $this->api('GET', $url, [], $this->student)->assertOk();
            $this->assertStringNotContainsString('Bí mật', json_encode($r->json(), JSON_UNESCAPED_UNICODE));
            $this->assertDoesNotMatchRegularExpression('/"(?:ghi_chu_noi_bo[^" ]*|disk|duong_dan_file|sha256|nguoi_thuc_hien_id)"\s*:/', $r->getContent());
        }
        foreach (['DUYET', 'MIEN', 'BAN_GIAY', 'CHON_PHIEN_BAN'] as $action) {
            $this->schoolAct($doc, $action, [], $this->student)->assertForbidden();
        }
        $this->api('PUT', $this->schoolUrl($doc), $this->fields(), $this->student)->assertForbidden();
        $this->api('DELETE', $this->schoolUrl($doc), [], $this->admin)->assertStatus(405);
        foreach ([fn () => $doc->delete(), fn () => $doc->lichSu()->first()->delete(), fn () => $doc->lichSu()->first()->update(['noi_dung_cong_khai' => 'Overwrite'])] as $write) {
            try {
                $write();
                $this->fail('Expected append-only guard');
            } catch (LogicException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
    }

    public function test_private_upload_and_review_roll_back_when_history_fails(): void
    {
        $doc = $this->checklist();
        $this->schoolUpload($doc)->assertCreated();
        $before = $doc->fresh()->getAttributes();
        $paths = Storage::disk(FileGiayTo::DISK)->allFiles();
        foreach (['upload', 'review'] as $action) {
            LichSuYeuCauGiayTo::created(fn () => throw new RuntimeException('History failed'));
            $this->withoutExceptionHandling();
            try {
                $action === 'upload' ? $this->schoolUpload($doc) : $this->schoolReview($doc);
                $this->fail('Expected rollback');
            } catch (RuntimeException $e) {
                $this->assertSame('History failed', $e->getMessage());
            } finally {
                LichSuYeuCauGiayTo::flushEventListeners();
                $this->withExceptionHandling();
            }
            $this->assertSame($before, $doc->fresh()->getAttributes());
            $this->assertSame($paths, Storage::disk(FileGiayTo::DISK)->allFiles());
            $this->assertSame('CHO_DUYET', PhienBanGiayTo::firstOrFail()->trang_thai_duyet);
            $this->assertDatabaseCount('lich_su_yeu_cau_giay_to', 2);
        }
    }

    public function test_owner_xor_fk_unique_and_c1_pointer_remain_enforced(): void
    {
        $doc = $this->checklist();
        $this->schoolUpload($doc)->assertCreated();
        $version = PhienBanGiayTo::firstOrFail();
        foreach ([fn () => DB::table('phien_ban_giay_to')->where('id', $version->id)->update(['giay_to_ho_so_id' => $this->doc->id]),
            fn () => DB::table('phien_ban_giay_to')->where('id', $version->id)->update(['yeu_cau_giay_to_truong_id' => null]),
            fn () => DB::table('phien_ban_giay_to')->where('id', $version->id)->update(['yeu_cau_giay_to_truong_id' => 999]),
            fn () => DB::table('giay_to_ho_so')->where('id', $this->doc->id)->update(['phien_ban_hien_tai_id' => $version->id]),
            fn () => DB::table('phien_ban_giay_to')->insert(array_replace(array_diff_key($version->getAttributes(), ['id' => 1]), ['duong_dan_file' => 'different-private-path.png'])),
            fn () => DB::table('yeu_cau_giay_to_truong')->where('id', $doc->id)->update(['trang_thai_ban_giay' => 'DA_NHAN'])] as $write) {
            try {
                $write();
                $this->fail('Expected constraint violation');
            } catch (QueryException $e) {
                $this->assertNotEmpty($e->getMessage());
            }
        }
        foreach (['000004_create_yeu_cau_giay_to_truong_table', '000005_extend_phien_ban_giay_to_c2', '000006_create_lich_su_yeu_cau_giay_to_table'] as $name) {
            try {
                (require database_path('migrations/2026_10_11_'.$name.'.php'))->down();
                $this->fail('Expected guard');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('rollback', $e->getMessage());
            }
        }
    }

    public function test_reselecting_common_supplement_needs_reason_and_paper_acceptance_is_separate(): void
    {
        $a = $this->checklist('CHUNG');
        $b = $this->checklist('CHUNG', 2);
        $version = $this->commonFile();
        foreach ([$a, $b] as $doc) {
            $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk();
        }
        $this->schoolReview($a)->assertOk();
        $this->schoolAct($a, 'YEU_CAU_BO_SUNG', ['noi_dung' => 'Cần kiểm tra lại'])->assertOk();
        $this->schoolAct($a, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertUnprocessable();
        $this->schoolAct($a, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id, 'noi_dung' => 'Trường xác nhận dùng lại bản này'])->assertOk();
        $this->schoolReview($a)->assertOk();
        $this->schoolAct($a, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk();
        $this->assertSame('CHUA_XAC_NHAN', $b->fresh()->trang_thai_ban_giay);
        $this->assertSame('CHUA_XAC_NHAN', $this->doc->fresh()->trang_thai_ban_giay);
        $this->commonFile();
        $this->assertSame($version->id, $a->fresh()->phien_ban_duoc_chon_id);
        $this->assertSame('COMPLETED', $a->fresh()->trang_thai);
        $this->assertSame('SUBMITTED', $b->fresh()->trang_thai);
    }

    public function test_editing_received_paper_requires_reason_and_preserves_old_snapshots(): void
    {
        $doc = $this->checklist('CHUNG');
        $version = $this->commonFile();
        $this->schoolAct($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $version->id])->assertOk();
        $this->schoolReview($doc)->assertOk();
        $this->schoolAct($doc, 'BAN_GIAY', ['trang_thai_ban_giay' => 'DA_NHAN'])->assertOk();
        $data = array_replace($this->fields(), ['yeu_cau_ban_giay' => false, 'phien_ban_cap_nhat' => (int) $doc->lichSu()->max('id')]);
        $this->api('PUT', $this->schoolUrl($doc), $data, $this->admin)->assertUnprocessable();
        $this->assertSame('DA_NHAN', $doc->fresh()->trang_thai_ban_giay);
        $this->api('PUT', $this->schoolUrl($doc), $data + ['noi_dung' => 'Trường đổi yêu cầu'], $this->admin)->assertOk()
            ->assertJsonPath('data.trang_thai', 'NOT_SUBMITTED')->assertJsonPath('data.phien_ban_duoc_chon', null);
        $history = $doc->lichSu()->latest('id')->firstOrFail();
        $this->assertSame('DA_NHAN', $history->truoc['trang_thai_ban_giay']);
        $this->assertNotNull($history->truoc['ngay_nhan_ban_giay']);
        $this->assertNull($history->sau['ngay_nhan_ban_giay']);
        $this->api('GET', $this->schoolUrl($doc).'/phien-ban/'.$version->id.'/file', [], $this->student)->assertOk()->streamedContent();
        $this->api('PUT', $this->schoolUrl($doc), $data + ['nguon_tai_lieu' => 'RIENG'], $this->admin)->assertUnprocessable();
    }
}
