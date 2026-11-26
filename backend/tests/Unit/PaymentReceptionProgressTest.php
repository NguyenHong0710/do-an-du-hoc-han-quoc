<?php

namespace Tests\Unit;

use App\Models\GiaiDoanHoSo;
use App\Models\HoSoDuHoc;
use App\Models\TienDoHoSo;
use App\Support\Buoc02;
use App\Support\KhoiTaoHoSoDuHoc;
use App\Support\ThanhToanHp;
use App\Support\TinhTienDoHoSo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/** Hand-built disposable in-memory fixtures only; no migrations or live database. */
class PaymentReceptionProgressTest extends TestCase
{
    private HoSoDuHoc $file;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        Http::preventStrayRequests();
        $this->travelTo(now()->setDate(2026, 11, 18)->setTime(12, 0));
        Schema::create('hop_dong', function (Blueprint $t) {
            $t->id(); $t->integer('ho_so_du_hoc_id'); $t->string('trang_thai'); $t->dateTime('hoan_tat_luc')->nullable();
        });
        Schema::create('thu_hop_dong', function (Blueprint $t) {
            $t->id(); $t->integer('hop_dong_id'); $t->integer('dot'); $t->dateTime('xac_nhan_luc')->nullable();
            $t->unique(['hop_dong_id', 'dot']);
        });
        Schema::create('giai_doan_ho_so', function (Blueprint $t) {
            $t->id(); $t->string('ma_giai_doan'); $t->string('ten_giai_doan'); $t->integer('thu_tu');
            $t->integer('giai_doan_cha_id')->nullable(); $t->string('cach_xac_dinh');
        });
        Schema::create('tien_do_ho_so', function (Blueprint $t) {
            $t->id(); $t->integer('ho_so_du_hoc_id'); $t->integer('giai_doan_ho_so_id'); $t->string('trang_thai')->nullable();
            $t->dateTime('ngay_bat_dau')->nullable(); $t->dateTime('ngay_hoan_thanh')->nullable();
        });
        foreach ([...KhoiTaoHoSoDuHoc::CHINH, ...KhoiTaoHoSoDuHoc::CON] as $i => $code) {
            DB::table('giai_doan_ho_so')->insert(['id' => 100 + $i, 'ma_giai_doan' => $code, 'ten_giai_doan' => $code,
                'thu_tu' => $i < 13 ? $i + 1 : $i - 12, 'giai_doan_cha_id' => $i >= 13 ? 102 : null,
                'cach_xac_dinh' => $i === 2 ? 'TU_BUOC_CON' : ($i === 13 ? 'TU_GIAY_TO' : 'THU_CONG')]);
            DB::table('tien_do_ho_so')->insert(['ho_so_du_hoc_id' => 1, 'giai_doan_ho_so_id' => 100 + $i,
                'trang_thai' => in_array($i, [2, 13]) ? null : 'NOT_STARTED']);
        }
        $this->file = new HoSoDuHoc;
        $this->file->id = 1;
        DB::table('hop_dong')->insert(['id' => 10, 'ho_so_du_hoc_id' => 1, 'trang_thai' => 'HOAN_TAT', 'hoan_tat_luc' => '2026-11-17 09:00:00']);
    }

    private function receipt(int $stage = 1, ?string $at = '2026-11-18 08:00:00', int $contract = 10): void
    {
        DB::table('thu_hop_dong')->insert(['hop_dong_id' => $contract, 'dot' => $stage, 'xac_nhan_luc' => $at]);
    }

    private function progress(string $role = 'STUDENT'): array
    {
        return TinhTienDoHoSo::calculate(GiaiDoanHoSo::all(), $this->file->tienDoHoSo()->get(), collect(), false,
            $role !== 'STUDENT', receptionCompletedAt: ThanhToanHp::receptionCompletedAt($this->file));
    }

    public function test_unpaid_or_unconfirmed_first_installment_never_completes_reception(): void
    {
        $this->assertSame('NOT_STARTED', $this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->receipt(at: null);
        $this->assertNull(ThanhToanHp::receptionCompletedAt($this->file));
        $this->assertSame('NOT_STARTED', $this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->assertFalse(Buoc02::reception($this->file));
    }

    public function test_confirmed_payment_completes_only_step_one_for_all_roles_without_writes(): void
    {
        $before = $this->progress();
        $this->receipt();
        DB::enableQueryLog();
        foreach (['ADMIN', 'STAFF', 'STUDENT'] as $role) {
            $result = $this->progress($role);
            $this->assertSame('COMPLETED', $result['items'][0]['trang_thai_hieu_luc']);
            $this->assertSame(100.0, $result['items'][0]['phan_tram']);
            $this->assertSame('2026-11-18T08:00:00.000000Z', $result['items'][0]['ngay_hoan_thanh']);
            $this->assertSame('TU_THANH_TOAN', $result['items'][0]['cach_xac_dinh']);
            foreach (array_slice($result['items'], 1) as $i => $node) {
                $this->assertSame($before['items'][$i + 1]['trang_thai_hieu_luc'], $node['trang_thai_hieu_luc']);
            }
        }
        $this->assertTrue(Buoc02::reception($this->file));
        $this->assertSame($this->progress(), $this->progress(), 'Duplicate events/reads have exactly the same projection.');
        foreach (DB::getQueryLog() as $query) $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|alter|create)/i', $query['query']);
        $this->assertSame('NOT_STARTED', TienDoHoSo::first()->trang_thai, 'Derived state must not modify stored progress.');
        $this->assertSame(1, DB::table('thu_hop_dong')->count());
    }

    public function test_duplicate_sepay_event_does_not_write_or_change_reception(): void
    {
        $this->receipt();
        Schema::create('ho_so_du_hoc', fn (Blueprint $t) => $t->id());
        DB::table('ho_so_du_hoc')->insert(['id' => 1]);
        Schema::create('thong_bao_thanh_toan', function (Blueprint $t) {
            $t->id(); $t->integer('hop_dong_id'); $t->string('ma_thanh_toan');
        });
        Schema::create('giao_dich_sepay', function (Blueprint $t) {
            $t->id(); $t->string('moi_truong'); $t->string('provider_id'); $t->string('fingerprint');
        });
        config(['payments.mode' => 'simulation']);
        $data = ['id' => 98765, 'gateway' => 'MBBank', 'accountNumber' => '000000000000',
            'code' => 'HPT00123456', 'content' => 'Thanh toan HPT00123456', 'transferType' => 'in',
            'transferAmount' => 26000000, 'transactionDate' => '2026-11-18 15:00:00',
            'referenceCode' => 'SIM-DUPLICATE-ONLY', 'status_present' => false];
        $fingerprint = hash('sha256', json_encode(['98765', $data['gateway'], $data['accountNumber'], '',
            $data['code'], $data['content'], 'in', '26000000', $data['transactionDate'], $data['referenceCode'], false], JSON_THROW_ON_ERROR));
        DB::table('thong_bao_thanh_toan')->insert(['id' => 1, 'hop_dong_id' => 10, 'ma_thanh_toan' => $data['code']]);
        DB::table('giao_dich_sepay')->insert(['moi_truong' => 'simulation', 'provider_id' => '98765', 'fingerprint' => $fingerprint]);
        $before = $this->progress();
        DB::enableQueryLog();
        for ($i = 0; $i < 2; $i++) {
            \App\Support\XuLySePay::receive($data, json_encode($data, JSON_THROW_ON_ERROR));
            $this->assertSame($before, $this->progress());
        }
        foreach (DB::getQueryLog() as $query) $this->assertDoesNotMatchRegularExpression('/^\s*(insert|update|delete|alter|create)/i', $query['query']);
        $this->assertSame(1, DB::table('thu_hop_dong')->count());
        $this->assertSame(1, DB::table('giao_dich_sepay')->count());
    }

    public function test_contract_must_be_signed_and_completion_appears_when_signature_condition_is_met(): void
    {
        $this->receipt();
        foreach ([['trang_thai' => 'CHO_ADMIN'], ['trang_thai' => 'HOAN_TAT', 'hoan_tat_luc' => null]] as $values) {
            DB::table('hop_dong')->where('id', 10)->update($values);
            $this->assertSame('NOT_STARTED', $this->progress()['items'][0]['trang_thai_hieu_luc']);
            $this->assertFalse(Buoc02::reception($this->file));
        }
        DB::table('hop_dong')->where('id', 10)->update(['hoan_tat_luc' => '2026-11-18 10:00:00']);
        $this->assertSame('COMPLETED', $this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->assertSame('2026-11-18T10:00:00.000000Z', $this->progress()['items'][0]['ngay_hoan_thanh']);
    }

    public function test_later_installments_do_not_complete_or_change_step_one(): void
    {
        $this->receipt(2); $this->receipt(3);
        $this->assertSame('NOT_STARTED', $this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->receipt();
        $first = $this->progress()['items'][0];
        DB::table('thu_hop_dong')->whereIn('dot', [2, 3])->update(['xac_nhan_luc' => '2026-11-18 11:00:00']);
        $this->assertSame($first, $this->progress()['items'][0]);
    }

    public function test_old_contract_other_dossier_and_future_confirmation_do_not_qualify(): void
    {
        $this->receipt(at: '2026-11-19 10:00:00');
        $this->assertNull(ThanhToanHp::receptionCompletedAt($this->file));
        DB::table('thu_hop_dong')->update(['xac_nhan_luc' => '2026-11-18 08:00:00']);
        DB::table('hop_dong')->insert(['id' => 11, 'ho_so_du_hoc_id' => 1, 'trang_thai' => 'HOAN_TAT', 'hoan_tat_luc' => '2026-11-18 10:00:00']);
        $this->assertSame('NOT_STARTED', $this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->file->id = 2;
        $this->assertNull(ThanhToanHp::receptionCompletedAt($this->file));
    }

    public function test_invalid_or_missing_reception_is_not_silently_repaired(): void
    {
        $this->receipt();
        DB::table('tien_do_ho_so')->where('giai_doan_ho_so_id', 100)->update(['trang_thai' => 'PROCESSING']);
        $this->assertNull($this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->assertFalse(Buoc02::reception($this->file));
        DB::table('tien_do_ho_so')->where('giai_doan_ho_so_id', 100)->delete();
        $this->assertNull($this->progress()['items'][0]['trang_thai_hieu_luc']);
        $this->assertFalse(Buoc02::reception($this->file));
    }
}
