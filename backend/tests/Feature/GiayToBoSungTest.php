<?php

namespace Tests\Feature;

use App\Models\DangKyTruong;
use App\Models\LichSuYeuCauGiayTo;
use App\Models\YeuCauGiayToTruong;
use App\Support\Buoc02;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\Buoc02TestCase;

class GiayToBoSungTest extends Buoc02TestCase
{
    public function test_workspace_totals_cover_all_authorized_pages_and_filters_do_not_change_totals(): void
    {
        $this->activate();$this->prepare();$this->requestSupplement();
        for($i=0;$i<12;$i++) {
            $file=$this->file->replicate();$file->ma_ho_so='HP-DASH-'.$i;$file->save();
        }
        $first=$this->api('GET','/ho-so-dang-ky?tong_quan=1',[],$this->staff)->assertOk();
        $this->assertSame(13,$first->json('data.tong_quan.ho_so'));
        $first->assertJsonCount(10,'data.items')->assertJsonPath('data.tong_quan.bo_sung',1);
        $this->api('GET','/ho-so-dang-ky?tong_quan=1&page=2',[],$this->staff)->assertOk()
            ->assertJsonCount(3,'data.items')->assertJsonPath('data.tong_quan',$first->json('data.tong_quan'));
        $this->api('GET','/ho-so-dang-ky?tong_quan=1&search=HP-DASH-11',[],$this->staff)->assertOk()
            ->assertJsonCount(1,'data.items')->assertJsonPath('data.tong_quan',$first->json('data.tong_quan'));
        $this->api('GET','/ho-so-dang-ky?tong_quan=1&cong_viec=bo_sung',[],$this->staff)->assertOk()->assertJsonCount(1,'data.items');
        $outside=$this->account('STAFF');
        $this->api('GET','/ho-so-dang-ky?tong_quan=1',[],$outside)->assertOk()->assertJsonCount(0,'data.items')->assertJsonPath('data.tong_quan.ho_so',0);
        $student=$this->account('STUDENT');
        $this->api('GET','/ho-so-dang-ky?tong_quan=1',[],$student)->assertOk()->assertJsonCount(0,'data.items');
        $this->api('GET','/ho-so-dang-ky?tong_quan=1',[],$this->student)->assertOk()->assertJsonPath('data.tong_quan.ho_so',13);
        $this->file->trang_thai='DA_DONG';$this->file->save();
        $this->api('GET','/ho-so-dang-ky?tong_quan=1',[],$this->student)->assertOk()->assertJsonPath('data.tong_quan.bo_sung',0);
        $this->api('GET','/ho-so-dang-ky?tong_quan=1',[],$this->staff)->assertOk()->assertJsonPath('data.tong_quan.ho_so',12);
    }

    public function test_supplement_notification_links_to_exact_scoped_requirement_without_mutating_history(): void
    {
        $this->activate();$this->prepare();$doc=$this->requestSupplement();
        $before=LichSuYeuCauGiayTo::all()->toArray();
        $notice=$this->api('GET','/thong-bao',[],$this->student)->assertOk()->json('data.items.0');
        $this->assertSame('/hoc-sinh/ho-so/1/giay-to?yeuCau='.$doc->id.'#giay-to-ho-so',$notice['url']);
        $this->api('GET',$this->endpoint().'?yeu_cau_id='.$doc->id,[],$this->student)->assertOk()->assertJsonCount(1,'data.items');
        $this->api('GET',$this->endpoint().'?yeu_cau_id=99999',[],$this->student)->assertNotFound();
        $this->api('GET',$this->endpoint().'?yeu_cau_id='.$doc->id,[],$this->account('STAFF'))->assertNotFound();
        $this->assertSame($before,LichSuYeuCauGiayTo::all()->toArray());
    }

    public function test_private_scan_set_preserves_order_download_permissions_and_one_version(): void
    {
        $this->activate();$this->prepare();$doc=$this->requestSupplement();
        $revision=(int)$doc->lichSu()->max('id');
        $png=base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=');
        $files=[UploadedFile::fake()->createWithContent('mat-truoc.png',$png),UploadedFile::fake()->createWithContent('mat-sau.png',$png)];
        $response=$this->api('POST',$this->docUrl($doc).'/phien-ban',['files'=>$files,'phien_ban_cap_nhat'=>$revision],$this->student)->assertCreated();
        $this->assertCount(1,$doc->fresh()->phienBan);
        $version=$doc->fresh()->phienBanDuocChon;
        $this->assertSame(\App\Support\BoScan::MIME,$version->mime_type);
        $response->assertJsonPath('data.phien_ban_duoc_chon.files.0.ten_file_goc','mat-truoc.png')->assertJsonPath('data.phien_ban_duoc_chon.files.1.ten_file_goc','mat-sau.png');
        $download=$this->docUrl($doc).'/phien-ban/'.$version->id.'/file?file_index=1';
        foreach([$this->student,$this->staff,$this->admin] as $user)$this->api('GET',$download,[],$user)->assertOk();
        $this->api('GET',$download,[],$this->account('STAFF'))->assertNotFound();
        $this->api('POST',$this->docUrl($doc).'/phien-ban',['files'=>$files,'phien_ban_cap_nhat'=>$revision],$this->student)->assertConflict();
        $this->assertSame(1,$doc->phienBan()->count());
        $this->reviewSupplement($doc)->assertOk();
    }
    private function activate(): void
    {
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_10_25_000001_add_document_supplement_delivery.php'))->up();
    }

    private function prepare(bool $submitBoth = true): void
    {
        $this->api('PATCH', '/ho-so-du-hoc/1/buoc-02', ['thao_tac' => 'LUU', 'phien_ban' => 0, 'chuong_trinh_ids' => [1,2]], $this->student)->assertOk();
        foreach (DangKyTruong::all() as $row) $this->api('PATCH', '/ho-so-du-hoc/1/buoc-02', ['thao_tac' => 'DUYET',
            'phien_ban' => Buoc02::stage($this->file)->phien_ban, 'dang_ky_id' => $row->id], $this->staff)->assertOk();
        $this->choose()->assertOk(); $this->readyPaper(); $this->receive()->assertOk(); $this->stage('HOAN_THIEN_HO_SO')->assertOk();
        foreach (DangKyTruong::when(!$submitBoth, fn ($q) => $q->whereKey(1))->get() as $row) $this->api('PATCH', $this->path().'/'.$row->id.'/ghi-nhan', [
            'phien_ban_cap_nhat' => (int)$row->lichSu()->max('id'), 'trang_thai_hien_tai' => 'CHUAN_BI', 'trang_thai' => 'DA_NOP', 'ngay_nop' => now()->toIso8601String()], $this->staff)->assertOk();
    }

    private function endpoint(): string { return '/ho-so-du-hoc/1/giay-to-bo-sung'; }
    private function fields(array $extra = []): array
    {
        return [...['dang_ky_truong_id' => 1, 'ma_yeu_cau' => 'BS-TEST', 'ten_yeu_cau' => 'Xác nhận số dư',
            'mo_ta' => 'Trường yêu cầu xác nhận số dư còn hiệu lực.', 'ngay_yeu_cau_bo_sung' => now()->toIso8601String(),
            'han_bo_sung' => null, 'nguon_tai_lieu' => 'RIENG', 'yeu_cau_ban_giay' => false], ...$extra];
    }
    private function requestSupplement(array $extra = []): YeuCauGiayToTruong
    {
        $id = $this->api('POST', $this->endpoint(), $this->fields($extra), $this->staff)->assertCreated()->json('data.id');
        return YeuCauGiayToTruong::findOrFail($id);
    }
    private function docUrl($doc): string { return $this->path().'/'.$doc->dang_ky_truong_id.'/giay-to/'.$doc->id; }
    private function uploadSupplement($doc)
    {
        return $this->api('POST', $this->docUrl($doc).'/phien-ban', ['file' => UploadedFile::fake()->createWithContent('bo-sung.pdf', "%PDF-1.4\nSupplement"),
            'phien_ban_cap_nhat' => (int)$doc->lichSu()->max('id')], $this->student);
    }
    private function reviewSupplement($doc, string $action = 'DUYET', array $extra = [])
    {
        return $this->api('PATCH', $this->docUrl($doc).'/thao-tac', ['thao_tac' => $action,
            'phien_ban_cap_nhat' => (int)$doc->lichSu()->max('id'), 'phien_ban_giay_to_id' => $doc->fresh()->phien_ban_duoc_chon_id, ...$extra], $this->staff);
    }
    private function payload($doc): array
    {
        return ['phien_ban_cap_nhat' => (int)$doc->lichSu()->max('id'), 'ma_chong_trung' => (string)Str::uuid(), 'gui_luc' => now()->toIso8601String(), 'xac_nhan_da_gui' => true];
    }
    private function sendUrl($doc): string { return $this->endpoint().'/'.$doc->id.'/xac-nhan-gui'; }

    public function test_private_document_lifecycle_projects_one_delivery_and_preserves_steps_and_other_schools(): void
    {
        $this->activate(); $this->prepare();
        $before = [DangKyTruong::all()->toArray(), $this->file->giayToHoSo()->get()->toArray(), $this->file->tienDoHoSo()->get()->toArray()];
        $doc = $this->requestSupplement();
        $other = $this->requestSupplement(['dang_ky_truong_id' => 2]);
        $otherBefore = $other->getAttributes();
        $this->api('GET', '/thong-bao', [], $this->student)->assertOk()->assertJsonFragment(['tieu_de' => 'Trường yêu cầu bổ sung giấy tờ']);
        $this->api('GET', $this->endpoint(), [], $this->student)->assertOk()->assertJsonPath('data.pagination.total', 2)->assertJsonPath('data.can_tao', false);
        $this->uploadSupplement($doc)->assertCreated();
        $this->reviewSupplement($doc, 'TU_CHOI', ['noi_dung' => 'Ảnh mờ, cần nộp lại.'])->assertOk();
        $this->uploadSupplement($doc)->assertCreated();
        $this->reviewSupplement($doc)->assertOk()->assertJsonPath('data.tinh_trang_bo_sung', 'Đã chuẩn bị xong');
        $this->assertNull($doc->fresh()->gui_bo_sung_luc);
        $this->assertTrue($this->review()['hoan_thanh']);
        $this->travel(1)->minutes();
        $payload = $this->payload($doc);
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk()->assertJsonPath('data.tinh_trang_bo_sung', 'Đã gửi bổ sung');
        $events = $doc->lichSu()->count(); $notices = DB::table('thong_bao')->count();
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk();
        $this->assertSame($events, $doc->lichSu()->count()); $this->assertSame($notices, DB::table('thong_bao')->count());
        $this->assertSame($this->staff->id, (int) $doc->fresh()->suKienGui->nguoi_thuc_hien_id);
        $this->assertSame(now()->toIso8601String(), $doc->fresh()->gui_bo_sung_luc->toIso8601String());
        $history = $this->api('GET', $this->path().'/1/lich-su', [], $this->staff)->assertOk()->json('data.items');
        $sent = collect($history)->where('su_kien', 'GUI_BO_SUNG');
        $this->assertCount(1, $sent); $this->assertStringContainsString('Xác nhận số dư', $sent->first()['noi_dung']);
        $this->assertNotEmpty($sent->first()['nguoi_thuc_hien']);
        $this->api('GET', $this->endpoint().'?dang_ky_id=1&bo_sung=1', [], $this->student)->assertOk()->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.tinh_trang_bo_sung', 'Đã gửi bổ sung');
        $this->assertSame($before, [DangKyTruong::all()->toArray(), $this->file->giayToHoSo()->get()->toArray(), $this->file->tienDoHoSo()->get()->toArray()]);
        $this->assertSame($otherBefore, $other->fresh()->getAttributes());
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 0);
        $this->uploadSupplement($doc)->assertConflict();
        $this->api('POST', $this->sendUrl($doc), [...$payload, 'ma_chong_trung' => (string)Str::uuid()], $this->staff)->assertConflict();
    }

    public function test_common_file_can_be_reused_without_reopening_original_documents(): void
    {
        $this->activate(); $this->prepare();
        $before = $this->doc->fresh()->getAttributes();
        $doc = $this->requestSupplement(['nguon_tai_lieu' => 'CHUNG', 'loai_giay_to_id' => 1]);
        $this->reviewSupplement($doc, 'CHON_PHIEN_BAN', ['phien_ban_giay_to_id' => $this->doc->fresh()->phien_ban_hien_tai_id])->assertOk();
        $this->reviewSupplement($doc)->assertOk();
        $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->admin)->assertOk();
        $this->assertSame($before, $this->doc->fresh()->getAttributes());
        $this->assertTrue($this->review()['hoan_thanh']);
        $this->assertSame(0, $doc->phienBan()->count());
    }

    public function test_permissions_dates_stale_requests_and_invalid_preparation_are_enforced(): void
    {
        $this->activate(); $this->prepare(); $doc = $this->requestSupplement();
        $this->api('POST', $this->endpoint(), $this->fields(), $this->student)->assertForbidden();
        $outsider = $this->account('STAFF');
        $this->api('POST', $this->endpoint(), $this->fields(), $outsider)->assertNotFound();
        $this->api('GET', $this->endpoint(), [], $outsider)->assertNotFound();
        $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->student)->assertForbidden();
        $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $outsider)->assertNotFound();
        $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->staff)->assertConflict();
        $this->uploadSupplement($doc)->assertCreated();
        $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->staff)->assertConflict();
        $stale = $this->payload($doc); $this->reviewSupplement($doc)->assertOk();
        $this->api('POST', $this->sendUrl($doc), $stale, $this->staff)->assertConflict();
        foreach ([now()->subDay(), now()->addDay()] as $date) $this->api('POST', $this->sendUrl($doc), [...$this->payload($doc), 'gui_luc' => $date->toIso8601String()], $this->staff)->assertUnprocessable();
        $this->api('POST', $this->sendUrl($doc), [...$this->payload($doc), 'xac_nhan_da_gui' => false], $this->staff)->assertUnprocessable();
        $version = $doc->fresh()->phienBanDuocChon; Storage::disk('ho_so_private')->delete($version->duong_dan_file);
        $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->staff)->assertConflict();
        $this->assertNull($doc->fresh()->gui_bo_sung_luc);
    }

    public function test_delivery_rolls_back_atomically_when_history_write_fails(): void
    {
        $this->activate(); $this->prepare(); $doc = $this->requestSupplement();
        $this->uploadSupplement($doc)->assertCreated(); $this->reviewSupplement($doc)->assertOk();
        $count = DB::table('thong_bao')->count(); $history = $doc->lichSu()->count();
        LichSuYeuCauGiayTo::creating(fn () => throw new \RuntimeException('Simulated delivery history failure'));
        try { $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->staff)->assertStatus(500); }
        finally { LichSuYeuCauGiayTo::flushEventListeners(); }
        $this->assertNull($doc->fresh()->gui_bo_sung_luc); $this->assertSame($history, $doc->lichSu()->count());
        $this->assertSame($count, DB::table('thong_bao')->count());
    }

    public function test_cutover_preserves_legacy_checklists_and_closes_old_write_paths(): void
    {
        $this->prepare();
        $doc = $this->api('POST', $this->path().'/1/giay-to', ['ma_yeu_cau' => 'OLD', 'ten_yeu_cau' => 'Giấy tờ cũ', 'nguon_tai_lieu' => 'RIENG', 'yeu_cau_ban_giay' => false], $this->staff)->assertCreated()->json('data.id');
        $before = DB::table('yeu_cau_giay_to_truong')->get()->toArray(); $columns = array_keys((array)$before[0]);
        $this->activate();
        $this->assertEquals($before, DB::table('yeu_cau_giay_to_truong')->get($columns)->toArray());
        $added = ['ngay_yeu_cau_bo_sung', 'han_bo_sung', 'gui_bo_sung_luc'];
        $this->assertEqualsCanonicalizing($added, array_values(array_diff(\Illuminate\Support\Facades\Schema::getColumnListing('yeu_cau_giay_to_truong'), $columns)));
        foreach ($added as $column) $this->assertNull(DB::table('yeu_cau_giay_to_truong')->where('id', $doc)->value($column));
        $this->api('GET', $this->endpoint(), [], $this->student)->assertOk()->assertJsonPath('data.items.0.id', $doc)->assertJsonPath('data.items.0.ngay_yeu_cau_bo_sung', null);
        $this->api('GET', $this->path().'/1/giay-to/'.$doc.'/lich-su', [], $this->student)->assertOk()->assertJsonCount(1, 'data.items');
        $this->api('POST', $this->path().'/1/giay-to', ['ma_yeu_cau' => 'NEW', 'ten_yeu_cau' => 'Không tạo', 'nguon_tai_lieu' => 'RIENG', 'yeu_cau_ban_giay' => false], $this->staff)->assertStatus(410);
        $this->api('POST', $this->path().'/1/lan-nop', ['loai' => 'LAN_DAU', 'ma_ra_soat' => str_repeat('a',64), 'ma_chong_trung' => (string)Str::uuid(), 'nop_luc' => now()->toIso8601String(), 'xac_nhan_nop_thuc_te' => true], $this->staff)->assertStatus(410);
        $this->api('POST', $this->path().'/1/lan-nop', ['loai' => 'BO_SUNG', 'ma_ra_soat' => str_repeat('a',64), 'ma_chong_trung' => (string)Str::uuid(), 'nop_luc' => now()->toIso8601String(), 'xac_nhan_nop_thuc_te' => true], $this->admin)->assertStatus(410);
        $this->api('POST', $this->path().'/1/lan-nop/1/phan-hoi', ['ma_ra_soat' => str_repeat('a',64), 'phan_hoi' => 'YEU_CAU_BO_SUNG',
            'phan_hoi_luc' => now()->toIso8601String(), 'noi_dung_phan_hoi' => 'Không mở đường bổ sung cũ.', 'yeu_cau_bo_sung_ids' => [$doc]], $this->staff)->assertStatus(410);
        // The retained document APIs cannot mark a historical checklist as sent.
        $this->api('PUT', $this->path().'/1/giay-to/'.$doc, ['ma_yeu_cau' => 'OLD', 'ten_yeu_cau' => 'Giấy tờ cũ',
            'yeu_cau_ban_giay' => false, 'phien_ban_cap_nhat' => 1, 'gui_bo_sung_luc' => now()->toIso8601String()], $this->staff)
            ->assertUnprocessable()->assertJsonValidationErrors('gui_bo_sung_luc');
        $this->api('POST', $this->endpoint().'/'.$doc.'/xac-nhan-gui', ['phien_ban_cap_nhat' => 1,
            'ma_chong_trung' => (string)Str::uuid(), 'gui_luc' => now()->toIso8601String(), 'xac_nhan_da_gui' => true], $this->staff)->assertNotFound();
        $this->assertDatabaseCount('lan_nop_ho_so_truong', 0); $this->assertDatabaseCount('yeu_cau_giay_to_truong', 1);
        $this->assertDatabaseCount('lich_su_yeu_cau_giay_to', 1);
        $this->assertEquals($before, DB::table('yeu_cau_giay_to_truong')->get($columns)->toArray());
    }

    public function test_new_requests_require_correct_submitted_school_and_valid_dates(): void
    {
        $this->activate(); $this->prepare();
        $this->api('POST', $this->endpoint(), $this->fields(['dang_ky_truong_id' => 999]), $this->staff)->assertNotFound();
        foreach ([['ngay_yeu_cau_bo_sung' => now()->addDay()->toIso8601String()], ['ngay_yeu_cau_bo_sung' => now()->subDay()->toIso8601String()],
            ['han_bo_sung' => now()->subDay()->toIso8601String()], ['mo_ta' => '   ']] as $invalid) $this->api('POST', $this->endpoint(), $this->fields($invalid), $this->staff)->assertUnprocessable();
        DangKyTruong::findOrFail(1)->forceFill(['ket_thuc_theo_duoi_luc' => now()])->save();
        $this->api('POST', $this->endpoint(), $this->fields(), $this->staff)->assertConflict();
        $this->assertDatabaseCount('yeu_cau_giay_to_truong', 0);
    }

    public function test_missing_migration_is_read_only_and_does_not_change_schema(): void
    {
        $this->api('GET', $this->endpoint(), [], $this->staff)->assertOk()->assertJsonPath('data.san_sang', false);
        $this->api('POST', $this->endpoint(), $this->fields(), $this->staff)->assertStatus(503);
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('yeu_cau_giay_to_truong', 'ngay_yeu_cau_bo_sung'));
    }

    public function test_supplement_deadline_preserves_the_instant_from_an_offset_timestamp(): void
    {
        $this->activate(); $this->prepare();
        $deadline = now()->addDay()->setTimezone('Asia/Ho_Chi_Minh')->startOfMinute();
        $doc = $this->requestSupplement(['han_bo_sung' => $deadline->toIso8601String()]);
        $this->assertSame($deadline->timestamp, $doc->fresh()->han_bo_sung->timestamp);
        $this->api('GET', $this->endpoint(), [], $this->student)->assertOk()
            ->assertJsonPath('data.items.0.han_bo_sung', $deadline->toISOString());
    }

    public function test_pending_supplement_does_not_block_new_submission_to_another_school(): void
    {
        $this->activate(); $this->prepare(false); $doc = $this->requestSupplement();
        $two = DangKyTruong::findOrFail(2);
        $this->assertTrue($this->review()['hoan_thanh']);
        $this->api('PATCH', $this->path().'/2/ghi-nhan', ['phien_ban_cap_nhat' => (int)$two->lichSu()->max('id'),
            'trang_thai_hien_tai' => 'CHUAN_BI', 'trang_thai' => 'DA_NOP', 'ngay_nop' => now()->toIso8601String()], $this->staff)->assertOk();
        $this->assertSame('DA_NOP', $two->fresh()->trang_thai);
        $this->assertSame('NOT_SUBMITTED', $doc->fresh()->trang_thai);
        $this->assertNull($doc->fresh()->gui_bo_sung_luc);
    }

    public function test_supplement_preserves_interview_and_accepted_result(): void
    {
        $this->activate(); $this->prepare();
        $row = DangKyTruong::findOrFail(1);
        foreach (['CHO_PHONG_VAN', 'DAU'] as $state) {
            $row->forceFill(['trang_thai' => $state, 'ngay_phong_van' => now(),
                ...($state === 'DAU' ? ['ngay_ket_qua' => now(), 'noi_dung_ket_qua' => 'Đã đậu, bổ sung để nhập học.'] : [])])->save();
            $before = $row->fresh()->getAttributes();
            $doc = $this->requestSupplement(['ma_yeu_cau' => 'BS-'.$state]);
            $this->uploadSupplement($doc)->assertCreated(); $this->reviewSupplement($doc)->assertOk();
            $this->api('POST', $this->sendUrl($doc), $this->payload($doc), $this->staff)->assertOk();
            $this->assertSame($before, $row->fresh()->getAttributes());
            $this->assertNull($this->file->fresh()->chuong_trinh_truong_id);
        }
    }

    public function test_delivery_receipt_is_private_and_actor_comes_from_the_delivery_event(): void
    {
        $this->activate(); $this->prepare(); $doc = $this->requestSupplement();
        $this->uploadSupplement($doc)->assertCreated(); $this->reviewSupplement($doc)->assertOk();
        $oldHistory = $doc->lichSu()->orderBy('id')->get()->toArray();
        $payload = $this->payload($doc);
        $this->travel(2)->minutes(); // Actual sending can precede recording the confirmation.
        $response = $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk();
        $actor = $response->json('data.nguoi_xac_nhan_gui');
        $this->assertNotEmpty($actor);
        $event = $doc->fresh()->suKienGui;
        $this->assertSame(['schema_version' => 1, 'ma_chong_trung' => $payload['ma_chong_trung'],
            'phien_ban_cap_nhat' => $payload['phien_ban_cap_nhat'],
            'gui_luc' => \Carbon\CarbonImmutable::parse($payload['gui_luc'])->utc()->toISOString(),
            'xac_nhan_da_gui' => true], $event->sau['_meta']['gui_bo_sung']);
        $this->assertTrue($event->created_at->gt($doc->fresh()->gui_bo_sung_luc));
        $this->assertSame($oldHistory, $doc->lichSu()->where('id', '<', $event->id)->orderBy('id')->get()->toArray());
        foreach ([$this->student, $this->staff, $this->admin] as $user) {
            foreach ([$this->endpoint(), $this->docUrl($doc), $this->docUrl($doc).'/lich-su', $this->path().'/1/lich-su'] as $url) {
                $json = $this->api('GET', $url, [], $user)->assertOk()->getContent();
                $this->assertStringNotContainsString('_meta', $json);
                $this->assertStringNotContainsString($payload['ma_chong_trung'], $json);
            }
        }
        // A later non-delivery event must not replace the actual sender in the API.
        DB::table('yeu_cau_giay_to_truong')->where('id', $doc->id)->update(['nguoi_cap_nhat_id' => $this->admin->id]);
        $doc->lichSu()->create(['su_kien' => 'SUA', 'truoc' => $event->sau, 'sau' => $event->sau, 'nguoi_thuc_hien_id' => $this->admin->id]);
        $this->api('GET', $this->docUrl($doc), [], $this->staff)->assertOk()->assertJsonPath('data.nguoi_xac_nhan_gui', $actor);
        $this->api('GET', $this->docUrl($doc), [], $this->student)->assertOk()->assertJsonPath('data.nguoi_xac_nhan_gui', 'HP');
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk();
    }

    public function test_retries_compare_receipt_actor_and_payload_without_duplicate_history_or_notifications(): void
    {
        $this->activate(); $this->prepare(); $doc = $this->requestSupplement();
        $this->uploadSupplement($doc)->assertCreated(); $this->reviewSupplement($doc)->assertOk();
        $payload = $this->payload($doc);
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk();
        $before = [$doc->fresh()->getAttributes(), $doc->lichSu()->get()->toArray(), DB::table('thong_bao')->get()->toArray()];
        foreach ([['ma_chong_trung' => (string) Str::uuid()], ['phien_ban_cap_nhat' => $payload['phien_ban_cap_nhat'] + 1],
            ['gui_luc' => now()->subMinute()->toIso8601String()]] as $change) {
            $this->api('POST', $this->sendUrl($doc), [...$payload, ...$change], $this->staff)->assertConflict();
        }
        $this->api('POST', $this->sendUrl($doc), $payload, $this->admin)->assertConflict();
        $this->api('POST', $this->sendUrl($doc), [...$payload, '_meta' => ['gui_bo_sung' => $payload]], $this->staff)->assertUnprocessable();
        $this->api('POST', $this->sendUrl($doc), [...$payload, 'xac_nhan_da_gui' => false], $this->staff)->assertUnprocessable();
        $this->api('POST', $this->sendUrl($doc), [...$payload,
            'gui_luc' => \Carbon\CarbonImmutable::parse($payload['gui_luc'])->setTimezone('Asia/Ho_Chi_Minh')->toIso8601String()], $this->staff)->assertOk();
        $this->assertEquals($before, [$doc->fresh()->getAttributes(), $doc->lichSu()->get()->toArray(), DB::table('thong_bao')->get()->toArray()]);
    }

    public function test_missing_or_ambiguous_delivery_evidence_fails_closed(): void
    {
        $this->activate(); $this->prepare(); $doc = $this->requestSupplement();
        $this->uploadSupplement($doc)->assertCreated(); $this->reviewSupplement($doc)->assertOk();
        $payload = $this->payload($doc);
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk();
        $event = $doc->fresh()->suKienGui;
        $count = DB::table('thong_bao')->count(); $historyCount = $doc->lichSu()->count();
        $snapshot = $event->sau;
        unset($snapshot['_meta']);
        DB::table('lich_su_yeu_cau_giay_to')->where('id', $event->id)->update(['sau' => json_encode($snapshot)]);
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertConflict();
        DB::table('lich_su_yeu_cau_giay_to')->where('id', $event->id)->update(['sau' => json_encode($event->sau)]);
        $doc->lichSu()->create($event->only(['su_kien', 'truoc', 'sau', 'nguoi_thuc_hien_id']));
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertConflict();
        $this->assertSame($count, DB::table('thong_bao')->count());
        $this->assertSame($historyCount + 1, $doc->lichSu()->count());
    }

    public function test_notification_failure_rolls_back_receipt_and_retry_can_succeed(): void
    {
        $this->activate(); $this->prepare(); $doc = $this->requestSupplement();
        $this->uploadSupplement($doc)->assertCreated(); $this->reviewSupplement($doc)->assertOk();
        $payload = $this->payload($doc); $count = $doc->lichSu()->count(); $notices = DB::table('thong_bao')->count();
        \App\Models\ThongBao::creating(fn () => throw new \RuntimeException('Simulated notification failure'));
        try { $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertStatus(500); }
        finally { \App\Models\ThongBao::flushEventListeners(); }
        $this->assertNull($doc->fresh()->gui_bo_sung_luc);
        $this->assertNull($doc->fresh()->suKienGui);
        $this->assertSame($count, $doc->lichSu()->count());
        $this->assertSame($notices, DB::table('thong_bao')->count());
        $this->api('POST', $this->sendUrl($doc), $payload, $this->staff)->assertOk();
        $this->assertSame($count + 1, $doc->lichSu()->count());
        $this->assertSame($notices + 1, DB::table('thong_bao')->count());
    }
}
