<?php
namespace Tests\Feature;

use App\Models\GiayToHoSo;
use App\Support\ChecklistGiayTo;
use App\Support\DocumentHistoryBatch;
use App\Support\QuyTrinhBuoc03;
use App\Support\RequestSchema;
use App\Support\TiepNhanGiayTo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\BatchDocumentsTestCase;

class DocumentPerformanceTest extends BatchDocumentsTestCase
{
    public function test_metadata_is_reused_only_within_the_same_request_including_negative_results(): void
    {
        $this->app->instance('request', Request::create('/metadata', 'GET'));
        DB::enableQueryLog();
        $this->assertTrue(ChecklistGiayTo::ready());
        $this->assertTrue(QuyTrinhBuoc03::ready());
        $this->assertFalse(RequestSchema::hasColumn('giay_to_ho_so', 'missing_column'));
        $count = count(DB::getQueryLog());
        $this->assertGreaterThan(0, $count);
        for ($i = 0; $i < 10; $i++) {
            $this->assertTrue(ChecklistGiayTo::ready());
            $this->assertTrue(QuyTrinhBuoc03::ready());
            $this->assertFalse(RequestSchema::hasColumn('giay_to_ho_so', 'missing_column'));
        }
        $this->assertCount($count, DB::getQueryLog());
        $this->app->instance('request', Request::create('/metadata-next', 'GET'));
        $this->assertTrue(QuyTrinhBuoc03::ready());
        $this->assertGreaterThan($count, count(DB::getQueryLog()));
        DB::disableQueryLog();
    }

    public function test_new_http_request_rechecks_schema_and_keeps_the_not_ready_gate(): void
    {
        $this->api('GET', '/quy-trinh-buoc-03')->assertOk()->assertJsonPath('data.san_sang', true);
        // Test fixture only: no migration is loaded or executed.
        Schema::table('giay_to_ho_so', fn ($t) => $t->dropColumn('so_ban_da_nhan'));
        $this->api('GET', '/quy-trinh-buoc-03')->assertOk()->assertJsonPath('data.san_sang', false);
        $this->assertDatabaseCount('lich_su_giay_to', 0);
    }

    public function test_batch_keeps_latest_history_payload_hashes_and_reads_fresh_after_a_write(): void
    {
        $docs = GiayToHoSo::with(['loaiGiayTo', 'phienBanHienTai'])->orderBy('id')->get();
        foreach ($docs->take(2) as $doc) {
            foreach (['YEU_CAU_BAN_GIAY', 'TAI_LEN', 'CHON_BO_TEM', 'YEU_CAU_BAN_GIAY'] as $index => $event) {
                TiepNhanGiayTo::history($doc, $this->staff, $event, [],
                    ['so_ban_can_nop' => $index === 3 ? null : 2, 'huong_dan_nop' => $index === 3 ? '' : 'old'], 'Fixture');
            }
        }
        $expected = [];
        foreach ($docs as $doc) {
            $expected[$doc->id] = [TiepNhanGiayTo::view($doc), QuyTrinhBuoc03::documentSource($doc),
                $doc->lichSu()->where('su_kien', 'CHON_BO_TEM')->sharedLock()->max('id')];
        }
        DB::enableQueryLog(); DB::flushQueryLog();
        $batch = DocumentHistoryBatch::forDocuments($docs);
        foreach ($docs as $doc) {
            $this->assertSame($expected[$doc->id], [TiepNhanGiayTo::view($doc, $batch),
                QuyTrinhBuoc03::documentSource($doc, $batch), $batch->stampId($doc)]);
        }
        $this->assertCount(2, DB::getQueryLog(), 'Ten documents use two history queries, including latest paper payloads.');
        DB::disableQueryLog();
        $doc = $docs->first();
        TiepNhanGiayTo::history($doc, $this->staff, 'YEU_CAU_BAN_GIAY', [], ['so_ban_can_nop' => 9], 'Changed');
        $fresh = DocumentHistoryBatch::forDocuments($docs);
        $this->assertNotSame($expected[$doc->id][1], QuyTrinhBuoc03::documentSource($doc, $fresh));
        $this->assertSame(QuyTrinhBuoc03::documentSource($doc), QuyTrinhBuoc03::documentSource($doc, $fresh));
        $this->assertFalse(TiepNhanGiayTo::paperRequested($doc));
        $this->assertFalse(TiepNhanGiayTo::paperRequested($doc, $fresh));
    }

    public function test_document_uploaders_are_batched_and_next_request_reads_new_names(): void
    {
        foreach (GiayToHoSo::all() as $doc) {
            $v=\App\Models\PhienBanGiayTo::forceCreate(['giay_to_ho_so_id'=>$doc->id,'so_phien_ban'=>1,'ten_file_goc'=>'scan.pdf','mime_type'=>'application/pdf','kich_thuoc'=>1,'nguoi_tai_len_id'=>$this->student->id]);
            $doc->forceFill(['phien_ban_hien_tai_id'=>$v->id])->save();
        }
        DB::enableQueryLog(); DB::flushQueryLog();
        $this->api('GET','?per_page=1')->assertOk(); $one=count(DB::getQueryLog());
        DB::flushQueryLog();
        $r=$this->api('GET','?per_page=10')->assertOk()->assertJsonCount(10,'data.items');
        $this->assertSame($one,count(DB::getQueryLog()),'One and ten documents should use the same number of queries.');
        foreach ($r->json('data.items') as $doc) $this->assertSame('Student fixture',$doc['phien_ban_hien_tai']['nguoi_tai_len']);
        DB::disableQueryLog();
        DB::table('hoc_sinh')->where('id',1)->update(['ho_ten'=>'Updated student']);
        $this->api('GET','?per_page=10')->assertOk()->assertJsonPath('data.items.0.phien_ban_hien_tai.nguoi_tai_len','Updated student');
        $this->api('GET','?per_page=10',[],$this->otherStudent)->assertNotFound();
    }
}