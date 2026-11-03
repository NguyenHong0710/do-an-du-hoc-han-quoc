<?php

namespace Tests\Feature;

use App\Models\HopDong;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TiepNhanTestCase;

class HopDongWorkflowTest extends TiepNhanTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        (require database_path('migrations/2026_10_29_000001_create_contract_workflow.php'))->up();
    }

    private function url(): string
    {
        return '/ho-so-du-hoc/'.$this->file->id.'/hop-dong';
    }

    private function contract(): HopDong
    {
        return HopDong::where('ho_so_du_hoc_id', $this->file->id)->latest('id')->firstOrFail();
    }

    private function makeContract(array $extra = [], $user = null)
    {
        $current = HopDong::where('ho_so_du_hoc_id', $this->file->id)->latest('id')->first();

        return $this->api('POST', $this->url(), ['so_hop_dong' => 'HP-2026-001', 'tong_usd' => '4500',
            'files' => [UploadedFile::fake()->createWithContent('initial.pdf', "%PDF-1.4\nInitial contract fixture")],
            'hop_dong_hien_tai_id' => $current?->id, 'phien_ban' => $current?->phien_ban ?? 0, 'ly_do' => 'Điều chỉnh nội dung', ...$extra], $user ?? $this->admin);
    }

    private function uploadContract(string $kind, $user, array $extra = [])
    {
        $c = $this->contract();

        return $this->api('POST', $this->url().'/'.$c->id.'/tep', ['loai' => $kind, 'phien_ban' => $c->phien_ban,
            'files' => [UploadedFile::fake()->createWithContent('contract.pdf', "%PDF-1.4\nContract fixture")], ...$extra], $user);
    }

    private function action(string $action, $user = null, array $extra = [])
    {
        $c = $this->contract();

        return $this->api('POST', $this->url().'/'.$c->id.'/thao-tac', ['thao_tac' => $action, 'phien_ban' => $c->phien_ban, ...$extra], $user ?? $this->admin);
    }

    private function sent(): void
    {
        $this->makeContract()->assertCreated();
        $this->assertSame('CHO_HOC_VIEN', $this->contract()->trang_thai);
    }

    private function legacyDraft(): void
    {
        // Existing drafts still support manual send; new contracts are sent atomically on creation.
        $contract = HopDong::create(['ho_so_du_hoc_id' => $this->file->id, 'luot_ky' => 1,
            'so_hop_dong' => 'LEGACY-DRAFT', 'tong_usd' => '4500', 'trang_thai' => 'NHAP', 'nguoi_tao_id' => $this->admin->id]);
        \App\Support\QuyTrinhHopDong::event($this->file, $contract, $this->admin, 'TAO_LUOT_KY', 'Legacy draft fixture', [], $contract->toArray());
        $this->uploadContract('HP_GUI', $this->admin)->assertCreated();
    }

    private function readyForAdmin(): void
    {
        $this->sent();
        $this->uploadContract('HOC_VIEN_KY', $this->student)->assertCreated();
        $this->action('DUYET_HOC_VIEN', $this->staff)->assertOk();
        $this->uploadContract('HAI_BEN_KY', $this->staff)->assertCreated();
    }

    private function wordFile(bool $valid = true): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'hp-word-');
        unlink($path);
        $path .= '.zip';
        try {
            $zip = new \PharData($path, 0, null, \Phar::ZIP);
            $zip['[Content_Types].xml'] = '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>';
            $zip[$valid ? 'word/document.xml' : 'other.txt'] = '<?xml version="1.0"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Test contract</w:t></w:r></w:p></w:body></w:document>';
            unset($zip);

            return UploadedFile::fake()->createWithContent('contract.docx', file_get_contents($path));
        } finally {
            unlink($path);
        }
    }

    public function test_initial_pdf_and_word_are_private_and_bound_to_the_round_and_dossier(): void
    {
        $this->assertSame('private', config('filesystems.disks.ho_so_private.visibility'));
        $this->assertFalse(config('filesystems.disks.ho_so_private.serve'));
        foreach ([UploadedFile::fake()->createWithContent('initial.pdf', "%PDF-1.4\nInitial contract fixture"),
            UploadedFile::fake()->createWithContent('initial.doc', hex2bin('dba52d00').str_repeat("\0", 2048)), $this->wordFile()] as $upload) {
            $previous = HopDong::latest('id')->first();
            $this->makeContract(['files' => [$upload], 'phien_ban' => (string) ($previous?->phien_ban ?? 0),
                'hop_dong_hien_tai_id' => $previous ? (string) $previous->id : ''])->assertCreated();
            $contract = $this->contract();
            $this->assertSame('CHO_HOC_VIEN', $contract->trang_thai);
            $this->assertSame($this->file->id, $contract->ho_so_du_hoc_id);
            $tep = DB::table('tep_hop_dong')->where('hop_dong_id', $contract->id)->sole();
            $meta = json_decode($tep->files, true)[0];
            $this->assertSame('HP_GUI', $tep->loai);
            $this->assertSame(1, $tep->phien_ban);
            $this->assertSame($this->admin->id, $tep->nguoi_tai_len_id);
            $this->assertStringStartsWith('hop-dong/'.$contract->id.'/', $meta['path']);
            Storage::disk('ho_so_private')->assertExists($meta['path']);
            $download = $this->url().'/'.$contract->id.'/tep/'.$tep->id.'/0';
            $this->action('GUI', $this->staff)->assertConflict();
            $this->api('GET', $download, [], $this->student)->assertOk()->assertHeader('Content-Type', $meta['mime'])
                ->assertStreamedContent(file_get_contents($upload->getRealPath()));
            foreach ([$this->otherFile->hocSinh->nguoiDung, $this->account('STAFF')] as $other) {
                $this->api('GET', $download, [], $other)->assertNotFound();
            }
            $this->api('GET', $download)->assertUnauthorized();
            $wrongDossier = '/ho-so-du-hoc/'.$this->otherFile->id.'/hop-dong/'.$contract->id.'/tep/'.$tep->id.'/0';
            $this->api('GET', $wrongDossier, [], $this->admin)->assertNotFound();
        }
        $this->assertDatabaseCount('hop_dong', 3);
        $this->assertDatabaseCount('tep_hop_dong', 3);
        foreach (DB::table('tep_hop_dong')->get() as $tep) {
            $meta = json_decode($tep->files, true)[0];
            $this->assertSame($meta['sha256'], hash('sha256', Storage::disk('ho_so_private')->get($meta['path'])));
        }
    }

    public function test_initial_file_is_required_valid_and_creation_is_atomic(): void
    {
        foreach ([null, [], [UploadedFile::fake()->createWithContent('bad.doc', '<script>invalid</script>')],
            [$this->wordFile(false)], [UploadedFile::fake()->create('large.pdf', 10241, 'application/pdf')],
            [UploadedFile::fake()->createWithContent('bad.pdf', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aENsAAAAASUVORK5CYII='))]] as $files) {
            $this->makeContract(['files' => $files])->assertUnprocessable();
            $this->assertDatabaseCount('hop_dong', 0);
            $this->assertDatabaseCount('tep_hop_dong', 0);
            $this->assertDatabaseCount('lich_su_hop_dong', 0);
            $this->assertSame([], Storage::disk('ho_so_private')->allFiles());
        }
        foreach ([$this->student, $this->staff] as $user) {
            $this->makeContract([], $user)->assertForbidden();
        }
        $this->assertSame([], Storage::disk('ho_so_private')->allFiles());
        $this->makeContract(['tong_usd' => '2001'])->assertCreated();
        $before = DB::table('tep_hop_dong')->sole();
        $paths = Storage::disk('ho_so_private')->allFiles();
        $this->makeContract(['phien_ban' => '0'])->assertConflict();
        $this->assertSame($paths, Storage::disk('ho_so_private')->allFiles());
        $this->assertDatabaseCount('hop_dong', 1);
        $this->uploadContract('HP_GUI', $this->staff, ['files' => [$this->wordFile()]])->assertConflict();
        $this->assertSame($before->files, DB::table('tep_hop_dong')->where('id', $before->id)->value('files'));
        $this->assertDatabaseCount('tep_hop_dong', 1);
        $this->assertDatabaseCount('thong_bao', 1);
        $this->action('GUI')->assertConflict();
        $this->uploadContract('HOC_VIEN_KY', $this->student, ['files' => [$this->wordFile()]])->assertUnprocessable();
    }

    public function test_failed_initial_storage_does_not_leave_a_partial_contract(): void
    {
        Storage::partialMock()->shouldReceive('disk')->with('ho_so_private')->andReturn($disk = \Mockery::mock());
        $disk->shouldReceive('putFileAs')->once()->andReturn(false);
        $disk->shouldReceive('delete')->once()->andReturn(true);
        $this->makeContract()->assertUnprocessable();
        $this->assertDatabaseCount('hop_dong', 0);
        $this->assertDatabaseCount('tep_hop_dong', 0);
        $this->assertDatabaseCount('lich_su_hop_dong', 0);
    }

    public function test_complete_three_document_workflow_requires_admin_and_notifies_student(): void
    {
        $this->readyForAdmin();
        $this->assertSame('CHO_ADMIN', $this->contract()->trang_thai);
        $this->assertNull($this->contract()->hoan_tat_luc);
        $this->action('XAC_NHAN', $this->staff)->assertForbidden();
        $this->action('XAC_NHAN', $this->student)->assertForbidden();
        $this->action('XAC_NHAN')->assertOk();
        $this->assertSame('HOAN_TAT', $this->contract()->trang_thai);
        $this->assertSame('4500.00', $this->contract()->tong_usd);
        $this->assertNotNull($this->contract()->hoan_tat_luc);
        $this->assertDatabaseCount('tep_hop_dong', 3);
        $this->api('GET', '/thong-bao', [], $this->student)->assertOk()
            ->assertJsonPath('data.items.0.url', '/hoc-sinh/ho-so/'.$this->file->id.'/tien-do#hop-dong-thanh-toan');
        $this->action('XAC_NHAN')->assertConflict();
    }

    public function test_contract_only_deployment_keeps_payment_endpoints_closed(): void
    {
        config(['payments.mode' => 'disabled', 'payments.live_approved' => false,
            'payments.webhook_secret' => '', 'payments.account_number' => '', 'payments.account_name' => '']);
        $this->sent();
        $payments = '/ho-so-du-hoc/'.$this->file->id.'/thanh-toan';
        foreach ([$this->admin, $this->staff, $this->student] as $user) {
            $this->api('GET', $this->url(), [], $user)->assertOk()->assertJsonPath('data.san_sang', true);
            $this->api('GET', $payments, [], $user)->assertOk()->assertJsonPath('data.san_sang', false);
            $this->api('GET', $payments.'/1/checkout', [], $user)->assertStatus(503);
        }
        $this->api('POST', $payments.'/xem-truoc', [], $this->admin)->assertStatus(503);
        $this->api('POST', $payments.'/gui', [], $this->admin)->assertStatus(503);
        $this->postJson('/api/webhooks/sepay')->assertStatus(503);
        $this->assertFalse(Schema::hasTable('thong_bao_thanh_toan'));
    }

    public function test_reject_requires_reason_and_preserves_old_scan_versions(): void
    {
        $this->sent();
        $this->uploadContract('HOC_VIEN_KY', $this->student)->assertCreated();
        $first = DB::table('tep_hop_dong')->where('loai', 'HOC_VIEN_KY')->first();
        $this->action('YEU_CAU_LAI', $this->staff)->assertConflict();
        $this->action('YEU_CAU_LAI', $this->staff, ['ly_do' => 'Thiếu trang cuối'])->assertOk();
        $this->uploadContract('HOC_VIEN_KY', $this->student)->assertCreated();
        $this->assertSame(2, DB::table('tep_hop_dong')->where('loai', 'HOC_VIEN_KY')->count());
        $this->assertSame($first->files, DB::table('tep_hop_dong')->where('id', $first->id)->value('files'));
        $this->assertStringContainsString('Thiếu trang cuối', DB::table('thong_bao')->where('nguoi_nhan_id', $this->student->id)->latest('id')->value('noi_dung'));
    }

    public function test_roles_cannot_cross_dossiers_or_upload_wrong_document_kind(): void
    {
        $this->makeContract([], $this->staff)->assertForbidden();
        $this->sent();
        foreach ([$this->account('STAFF'), $this->otherFile->hocSinh->nguoiDung] as $other) {
            $this->api('GET', $this->url(), [], $other)->assertNotFound();
            $this->uploadContract('HOC_VIEN_KY', $other)->assertNotFound();
        }
        $this->uploadContract('HAI_BEN_KY', $this->student)->assertForbidden();
        $this->uploadContract('HOC_VIEN_KY', $this->staff)->assertForbidden();
        $this->file->update(['nhan_vien_id' => null]);
        $this->api('GET', $this->url(), [], $this->staff)->assertNotFound();
    }

    public function test_draft_and_unconfirmed_final_file_are_hidden_from_student(): void
    {
        $this->legacyDraft();
        $this->api('GET', $this->url(), [], $this->student)->assertJsonCount(0, 'data.items');
        $tep = DB::table('tep_hop_dong')->first();
        $download = $this->url().'/'.$this->contract()->id.'/tep/'.$tep->id.'/0';
        $this->api('GET', $download, [], $this->student)->assertNotFound();
        $this->action('GUI')->assertOk();
        $this->api('GET', $download, [], $this->student)->assertOk();
        $this->api('GET', $download, [], $this->account('STUDENT'))->assertNotFound();
        $this->uploadContract('HOC_VIEN_KY', $this->student)->assertCreated();
        $this->action('DUYET_HOC_VIEN')->assertOk();
        $this->uploadContract('HAI_BEN_KY', $this->admin)->assertCreated();
        $final = DB::table('tep_hop_dong')->where('loai', 'HAI_BEN_KY')->first();
        $url = $this->url().'/'.$this->contract()->id.'/tep/'.$final->id.'/0';
        $this->api('GET', $url, [], $this->student)->assertNotFound();
        $this->action('XAC_NHAN')->assertOk();
        $this->api('GET', $url, [], $this->student)->assertOk();
        $data = $this->api('GET', $this->url(), [], $this->student)->json();
        $this->assertStringNotContainsString('sha256', json_encode($data));
        $this->assertStringNotContainsString('hop-dong/', json_encode($data));
    }

    public function test_new_round_cannot_mix_old_files_and_stale_requests_do_not_duplicate(): void
    {
        $this->readyForAdmin();
        $old = $this->contract();
        $this->makeContract(['ly_do' => ''])->assertConflict();
        $this->makeContract()->assertCreated();
        $this->assertSame(2, $this->contract()->luot_ky);
        $this->action('XAC_NHAN')->assertConflict();
        $this->api('POST', $this->url().'/'.$old->id.'/thao-tac', ['thao_tac' => 'XAC_NHAN', 'phien_ban' => $old->phien_ban], $this->admin)->assertConflict();
        $this->uploadContract('HP_GUI', $this->admin)->assertConflict();
        $this->uploadContract('HP_GUI', $this->admin, ['phien_ban' => 0])->assertConflict();
        $this->assertDatabaseCount('tep_hop_dong', 4);
        $this->action('GUI')->assertConflict();
        $this->assertSame(3, DB::table('tep_hop_dong')->where('hop_dong_id', $old->id)->count());
    }

    public function test_closed_dossier_blocks_writes_and_file_hash_is_verified(): void
    {
        $this->sent();
        $tep = DB::table('tep_hop_dong')->first();
        $files = json_decode($tep->files, true);
        Storage::disk('ho_so_private')->put($files[0]['path'], 'tampered');
        $this->api('GET', $this->url().'/'.$this->contract()->id.'/tep/'.$tep->id.'/0', [], $this->student)->assertConflict();
        $this->file->update(['trang_thai' => 'DA_DONG']);
        $this->uploadContract('HOC_VIEN_KY', $this->student)->assertConflict();
        $this->makeContract()->assertConflict();
        $this->api('GET', $this->url(), [], $this->student)->assertOk();
    }

    public function test_notification_failure_rolls_back_state_and_history(): void
    {
        $this->legacyDraft();
        $count = DB::table('lich_su_hop_dong')->count();
        DB::unprepared("CREATE TRIGGER reject_contract_notice BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->action('GUI')->assertStatus(503);
        $this->assertSame('NHAP', $this->contract()->trang_thai);
        $this->assertSame($count, DB::table('lich_su_hop_dong')->count());
        $this->assertDatabaseCount('thong_bao', 0);
    }

    public function test_auto_send_notification_failure_rolls_back_new_contract_and_retry_notifies_once(): void
    {
        DB::unprepared("CREATE TRIGGER reject_contract_notice BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->makeContract()->assertStatus(503);
        foreach (['hop_dong', 'tep_hop_dong', 'lich_su_hop_dong', 'thong_bao'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
        DB::unprepared('DROP TRIGGER reject_contract_notice');
        $this->makeContract()->assertCreated();
        $this->assertSame('CHO_HOC_VIEN', $this->contract()->trang_thai);
        $this->assertDatabaseCount('thong_bao', 1);
        $this->action('GUI')->assertConflict();
        $this->assertDatabaseCount('thong_bao', 1);
    }

    public function test_invalid_upload_and_invalid_money_never_create_records(): void
    {
        foreach (['1e3', '-1', '0', '1999', '2000', '2000.01', '1000.001'] as $amount) {
            $response = $this->makeContract(['tong_usd' => $amount]);
            $this->assertContains($response->status(), [409, 422]);
        }
        $this->assertDatabaseCount('hop_dong', 0);
        $this->makeContract()->assertCreated();
        $this->uploadContract('HOC_VIEN_KY', $this->student, ['files' => [UploadedFile::fake()->createWithContent('bad.pdf', '<script>bad</script>')]])->assertUnprocessable();
        $this->assertDatabaseCount('tep_hop_dong', 1);
    }

    public function test_admin_cannot_complete_a_missing_or_corrupt_final_document(): void
    {
        $this->readyForAdmin();
        $files = json_decode(DB::table('tep_hop_dong')->where('loai', 'HAI_BEN_KY')->value('files'), true);
        Storage::disk('ho_so_private')->delete($files[0]['path']);
        $this->action('XAC_NHAN')->assertConflict();
        $this->assertSame('CHO_ADMIN', $this->contract()->trang_thai);
    }

    public function test_rejected_final_versions_are_kept_for_hp_but_not_published_to_student(): void
    {
        $this->readyForAdmin();
        $old = DB::table('tep_hop_dong')->where('loai', 'HAI_BEN_KY')->first();
        $this->action('TRA_HP', $this->admin, ['ly_do' => 'Scan rõ trang cuối'])->assertOk();
        $this->uploadContract('HAI_BEN_KY', $this->staff)->assertCreated();
        $this->action('XAC_NHAN')->assertOk();
        $student = $this->api('GET', $this->url(), [], $this->student)->assertOk()->json('data.items.0.teps');
        $this->assertCount(3, $student);
        $this->assertNotContains($old->id, array_column($student, 'id'));
        $this->api('GET', $this->url(), [], $this->admin)->assertJsonCount(4, 'data.items.0.teps');
        $this->api('GET', $this->url().'/'.$this->contract()->id.'/tep/'.$old->id.'/0', [], $this->student)->assertNotFound();
    }

    public function test_contract_events_appear_in_existing_journal_without_exposing_drafts(): void
    {
        $this->legacyDraft();
        $journal = '/ho-so-du-hoc/'.$this->file->id.'/nhat-ky';
        $this->api('GET', $journal, [], $this->student)->assertOk()->assertJsonCount(0, 'data.items');
        $this->api('GET', $journal, [], $this->admin)->assertOk()->assertJsonCount(2, 'data.items');
        $this->uploadContract('HP_GUI', $this->staff)->assertCreated();
        $this->action('GUI')->assertOk();
        $items = $this->api('GET', $journal, [], $this->student)->assertOk()->json('data.items');
        $this->assertCount(1, $items);
        $this->assertStringContainsString('HP gửi hợp đồng', $items[0]['noi_dung']);
        $this->assertSame([], $items[0]['ghi_chu']);
        $this->api('GET', $journal, [], $this->account('STAFF'))->assertNotFound();
    }

    public function test_multiple_scans_keep_order_and_do_not_enter_buoc03_checklist(): void
    {
        $docs = DB::table('giay_to_ho_so')->count();
        $this->sent();
        $this->uploadContract('HOC_VIEN_KY', $this->student, ['files' => [
            UploadedFile::fake()->createWithContent('trang-1.pdf', "%PDF-1.4\nPage one"),
            UploadedFile::fake()->createWithContent('trang-2.pdf', "%PDF-1.4\nPage two"),
        ]])->assertCreated();
        $files = json_decode(DB::table('tep_hop_dong')->where('loai', 'HOC_VIEN_KY')->value('files'), true);
        $this->assertSame(['trang-1.pdf', 'trang-2.pdf'], array_column($files, 'name'));
        $this->assertSame($docs, DB::table('giay_to_ho_so')->count());
        $this->assertDatabaseCount('phien_ban_giay_to', 0);
    }
}
