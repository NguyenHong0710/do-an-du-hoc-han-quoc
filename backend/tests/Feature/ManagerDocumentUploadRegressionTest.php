<?php

namespace Tests\Feature;

use App\Models\GiayToHoSo;
use App\Models\PhienBanGiayTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\BatchDocumentsTestCase;

/** Upload regression on a handwritten RAM schema; no migrations or real database. */
class ManagerDocumentUploadRegressionTest extends BatchDocumentsTestCase
{
    private function pdf(string $name = 'scan.pdf', string $text = 'Manager upload'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n".$text);
    }

    private function state(): array
    {
        $state = [];
        foreach (['giay_to_ho_so', 'phien_ban_giay_to', 'lich_su_giay_to', 'ban_giay_ho_so', 'thong_bao', 'tien_do_ho_so'] as $table) {
            $state[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }
        foreach (Storage::disk('ho_so_private')->allFiles() as $path) {
            $state['files'][$path] = hash('sha256', Storage::disk('ho_so_private')->get($path));
        }
        return $state;
    }

    public function test_single_and_multiple_files_download_exact_bytes_for_all_authorized_roles(): void
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jGmQAAAAASUVORK5CYII=');
        $this->api('POST', '/1/phien-ban', [
            'phien_ban_cap_nhat' => 0,
            'file' => UploadedFile::fake()->createWithContent('scan.png', $png),
        ], $this->admin)->assertCreated();
        $old = PhienBanGiayTo::first()->getAttributes();
        $this->api('POST', '/1/phien-ban', [
            'phien_ban_cap_nhat' => $this->revision(1)['phien_ban_cap_nhat'],
            'files' => [$this->pdf('front.pdf', 'Front'), $this->pdf('back.pdf', 'Back')],
        ], $this->staff)->assertCreated();
        $new = PhienBanGiayTo::latest('id')->first();
        foreach ([$this->admin, $this->staff, $this->student] as $user) {
            $this->api('GET', '/1', [], $user)->assertOk()
                ->assertJsonPath('data.phien_ban_hien_tai.id', $new->id)
                ->assertJsonPath('data.phien_ban_hien_tai.trang_thai_duyet', 'CHO_DUYET');
            $this->api('GET', '/1/phien-ban/'.$old['id'].'/file?xem=1', [], $user)
                ->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent($png);
            foreach (['Front', 'Back'] as $index => $bytes) {
                $response = $this->api('GET', '/1/phien-ban/'.$new->id.'/file?file_index='.$index.'&xem=0', [], $user)
                    ->assertOk()->assertHeader('Content-Type', 'application/pdf')
                    ->assertHeader('X-Content-Type-Options', 'nosniff')
                    ->assertStreamedContent("%PDF-1.4\n".$bytes);
                $this->assertStringContainsString('attachment', $response->headers->get('Content-Disposition'));
                $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            }
        }
        $this->assertSame($old, PhienBanGiayTo::find($old['id'])->getAttributes());
    }

    public function test_private_reads_and_uploads_are_scoped_and_inactive_accounts_cannot_write(): void
    {
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $this->admin)->assertCreated();
        $id = PhienBanGiayTo::first()->id;
        $before = $this->state();
        foreach ([$this->otherStaff, $this->otherStudent] as $user) {
            foreach (['/1', '/1/phien-ban', '/1/lich-su', '/1/phien-ban/'.$id.'/file'] as $url) {
                $this->api('GET', $url, [], $user)->assertNotFound();
            }
            $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => $this->revision(1)['phien_ban_cap_nhat'], 'file' => $this->pdf()], $user)->assertNotFound();
        }
        $this->api('GET', '/2/phien-ban/'.$id.'/file', [], $this->admin)->assertNotFound();
        $this->api('GET', '/1/phien-ban/'.$id.'/file?file_index=1', [], $this->student)->assertNotFound();
        $this->staff->forceFill(['trang_thai' => 'KHOA'])->save();
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => $this->revision(1)['phien_ban_cap_nhat'], 'file' => $this->pdf()], $this->staff)->assertUnauthorized();
        $this->assertSame($before, $this->state());
    }

    public function test_invalid_payloads_and_stale_multi_file_requests_leave_no_side_effects(): void
    {
        $before = $this->state();
        $invalid = [
            ['phien_ban_cap_nhat' => 0],
            ['phien_ban_cap_nhat' => 0, 'file' => UploadedFile::fake()->createWithContent('empty.pdf', '')],
            ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf(), 'files' => [$this->pdf()]],
            ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf(), 'nguoi_tai_len_id' => $this->student->id],
            ['file' => $this->pdf()],
            ['phien_ban_cap_nhat' => 0, 'file' => UploadedFile::fake()->createWithContent('large.pdf', "%PDF-1.4\n".str_repeat('x', 10485760))],
            ['phien_ban_cap_nhat' => 0, 'files' => [$this->pdf('one.pdf', str_repeat('x', 6 * 1024 * 1024)), $this->pdf('two.pdf', str_repeat('x', 5 * 1024 * 1024))]],
        ];
        foreach ($invalid as $payload) {
            $this->api('POST', '/1/phien-ban', $payload, $this->admin)->assertUnprocessable();
            $this->assertSame($before, $this->state());
        }
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $this->staff)->assertCreated();
        $before = $this->state();
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'files' => [$this->pdf(), $this->pdf()]], $this->admin)->assertConflict();
        $this->assertSame($before, $this->state());
    }

    public function test_failed_history_commit_rolls_back_single_and_multi_file_uploads(): void
    {
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $this->admin)->assertCreated();
        $before = $this->state();
        DB::unprepared("CREATE TRIGGER reject_upload_history BEFORE INSERT ON lich_su_giay_to BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        foreach ([$this->admin, $this->staff] as $user) {
            foreach ([['file' => $this->pdf()], ['files' => [$this->pdf(), $this->pdf()]]] as $payload) {
                $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => $this->revision(1)['phien_ban_cap_nhat'], ...$payload], $user)->assertStatus(503);
                $this->assertSame($before, $this->state());
            }
        }
    }

    public function test_unselected_waived_legacy_and_closed_documents_match_upload_capability(): void
    {
        foreach ([
            ['yeu_cau_nop' => false],
            ['yeu_cau_nop' => true, 'trang_thai' => 'NOT_REQUIRED'],
            ['yeu_cau_nop' => true, 'trang_thai' => 'NOT_SUBMITTED', 'duong_dan_file' => 'legacy/scan.pdf'],
        ] as $attributes) {
            GiayToHoSo::find(1)->forceFill($attributes)->save();
            $before = $this->state();
            foreach ([$this->admin, $this->staff] as $user) {
                $this->api('GET', '/1', [], $user)->assertOk()->assertJsonPath('data.can_tai_file', false);
                $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $user)->assertConflict();
            }
            $this->assertSame($before, $this->state());
        }
        GiayToHoSo::find(1)->update(['duong_dan_file' => null]);
        $this->file->update(['trang_thai' => 'DA_DONG']);
        $before = $this->state();
        $this->api('GET', '/1', [], $this->admin)->assertOk()->assertJsonPath('data.can_tai_file', false);
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $this->admin)->assertConflict();
        $this->api('GET', '/1', [], $this->staff)->assertNotFound();
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $this->staff)->assertNotFound();
        $this->assertSame($before, $this->state());
    }

    public function test_rejected_version_survives_manager_resubmission_and_student_review_history(): void
    {
        $this->seedTimeline();
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => 0, 'file' => $this->pdf()], $this->admin)->assertCreated();
        $review = $this->reviews([1], 'TU_CHOI')['items'][0];
        unset($review['id'], $review['so_ban_can_nop'], $review['huong_dan_nop']);
        $this->api('PATCH', '/1/thao-tac', $review, $this->staff)->assertOk();
        $old = PhienBanGiayTo::first()->getAttributes();
        $timeline = DB::table('tien_do_ho_so')->get()->toJson();
        $this->api('POST', '/1/phien-ban', ['phien_ban_cap_nhat' => $this->revision(1)['phien_ban_cap_nhat'], 'file' => $this->pdf('clear.pdf')], $this->staff)->assertCreated();
        $this->api('GET', '/1', [], $this->student)->assertOk()->assertJsonPath('data.trang_thai', 'SUBMITTED')
            ->assertJsonPath('data.phien_ban_hien_tai.so_phien_ban', 2)
            ->assertJsonPath('data.phien_ban_hien_tai.trang_thai_duyet', 'CHO_DUYET');
        $this->api('GET', '/1/phien-ban', [], $this->student)->assertOk()->assertJsonCount(2, 'data.items');
        $this->assertSame($old, PhienBanGiayTo::find($old['id'])->getAttributes());
        $this->assertSame($timeline, DB::table('tien_do_ho_so')->get()->toJson());
        $this->assertNull(GiayToHoSo::find(1)->so_ban_da_nhan);
        $this->assertSame(0, DB::table('ban_giay_ho_so')->count());
    }
}
