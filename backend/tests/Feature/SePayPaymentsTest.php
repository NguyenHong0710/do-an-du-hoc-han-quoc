<?php

namespace Tests\Feature;

use App\Models\HopDong;
use App\Support\DoiSoatThanhToan;
use App\Support\ThanhToanHp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\TiepNhanTestCase;

class SePayPaymentsTest extends TiepNhanTestCase
{
    protected HopDong $contract;

    protected function setUp(): void
    {
        parent::setUp();
        (require database_path('migrations/2026_10_29_000001_create_contract_workflow.php'))->up();
        (require database_path('migrations/2026_10_29_000002_create_sepay_payments.php'))->up();
        (require database_path('migrations/2026_10_29_000003_round_hp_payments_to_vnd.php'))->up();
        config(['payments.mode' => 'simulation', 'payments.webhook_secret' => str_repeat('test-only-', 5),
            'payments.account_number' => '000000000000', 'payments.account_name' => 'HP TEST ONLY', 'payments.gateway' => 'MBBank']);
        $this->contract = HopDong::create(['ho_so_du_hoc_id' => $this->file->id, 'luot_ky' => 1, 'so_hop_dong' => 'SIM-001',
            'tong_usd' => '4500', 'trang_thai' => 'HOAN_TAT', 'nguoi_tao_id' => $this->admin->id, 'nguoi_xac_nhan_id' => $this->admin->id,
            'hoan_tat_luc' => now()->subDay(), 'phien_ban' => 1]);
    }

    private function url(): string
    {
        return '/ho-so-du-hoc/'.$this->file->id.'/thanh-toan';
    }

    private function input(int $stage = 1, array $extra = []): array
    {
        return ['hop_dong_id' => $this->contract->id, 'dot' => $stage, 'ty_gia' => '26000.125',
            'nguon_ty_gia' => 'Bảng tỷ giá fixture, không dùng tiền thật', 'chot_luc' => now()->subMinute()->format('Y-m-d\TH:i:sP'),
            'thay_the_id' => null, ...$extra];
    }

    private function sendNotice(int $stage = 1, array $extra = [])
    {
        $input = $this->input($stage, $extra);
        $quote = $this->api('POST', $this->url().'/xem-truoc', $input, $this->admin)->assertOk()->json('data');
        $id = $this->api('POST', $this->url().'/gui', [...$input, 'vnd_da_xem' => $quote['vnd'], 'tai_khoan_da_xem' => $quote['tai_khoan_nhan']], $this->admin)->assertCreated()->json('data.id');
        $this->assertMatchesRegularExpression('/^HPT[0-9]{8}$/D', DB::table('thong_bao_thanh_toan')->find($id)->ma_thanh_toan);

        return $id;
    }

    private function payload(int $id, array $extra = []): array
    {
        $n = DB::table('thong_bao_thanh_toan')->find($id);

        return ['id' => 92704 + $id, 'gateway' => 'MBBank', 'transactionDate' => now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
            'accountNumber' => '000000000000', 'code' => $n->ma_thanh_toan, 'content' => 'Thanh toan '.$n->ma_thanh_toan,
            'transferType' => 'in', 'transferAmount' => (int) $n->vnd, 'referenceCode' => 'SIM-BANK-'.$id, 'subAccount' => '', ...$extra];
    }

    private function webhook(array $payload, bool $valid = true, int $age = 0)
    {
        $raw = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $timestamp = (string) (now()->timestamp - $age);
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$raw, $valid ? config('payments.webhook_secret') : 'forged');

        return $this->call('POST', '/api/webhooks/sepay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SEPAY_TIMESTAMP' => $timestamp, 'HTTP_X_SEPAY_SIGNATURE' => $signature], $raw);
    }

    public function test_retired_hpk_codes_never_credit_contract_without_acceptance_table(): void
    {
        $this->assertFalse(Schema::hasTable('sepay_nghiem_thu'));
        $id = $this->sendNotice();
        $payload = $this->payload($id, ['code'=>'HPK12345678', 'content'=>'HPK12345678', 'transferAmount'=>5000]);
        $this->webhook($payload)->assertOk();
        $this->webhook($payload)->assertOk();
        $this->assertDatabaseCount('giao_dich_sepay', 1);
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do'=>'ACCEPTANCE_ONLY', 'trang_thai'=>'CAN_DOI_SOAT']);
        $this->webhook($this->payload($id, ['id'=>999999, 'referenceCode'=>'NORMAL-AFTER-HPK']))->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    private function milestone(string $code): void
    {
        $row = $this->file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', $code))->firstOrFail();
        $row->forceFill(['trang_thai' => 'COMPLETED', 'ngay_bat_dau' => now()->subDay(), 'ngay_hoan_thanh' => now()->subHour(),
            'nguoi_cap_nhat_id' => $this->admin->id, 'phien_ban' => 1])->save();
    }

    public function test_new_capabilities_follow_backend_guards_and_closed_file_notes_are_rejected(): void
    {
        $this->api('GET', $this->url(), [], $this->admin)->assertOk()->assertJsonPath('data.cac_dot.0.co_the_lap', true)
            ->assertJsonPath('data.cac_dot.1.trang_thai', 'CHUA_DU_DIEU_KIEN');
        $id = $this->sendNotice();
        $this->api('GET', '/ho-so-du-hoc/'.$this->file->id.'/hop-dong', [], $this->admin)->assertOk()->assertJsonPath('data.co_the_tao_luot_ky', false);
        $this->api('GET', $this->url(), [], $this->admin)->assertJsonPath('data.items.0.co_the_dieu_chinh', true);
        $this->webhook($this->payload($id, ['transferAmount' => 1]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->first();
        $this->api('GET', $this->url(), [], $this->admin)->assertJsonPath('data.items.0.co_the_dieu_chinh', false);
        $this->file->update(['trang_thai' => 'DA_DONG']);
        $this->api('GET', $this->url(), [], $this->admin)->assertJsonPath('data.co_the_ghi', false);
        $this->api('POST', $this->url().'/doi-soat/'.$tx->id.'/ghi-chu', ['noi_dung' => 'Ghi chú hồ sơ đã đóng', 'thong_bao_hoc_vien' => false], $this->admin)->assertConflict();
        config(['payments.mode' => 'disabled']);
        $this->api('POST', $this->url().'/doi-soat/'.$tx->id.'/ghi-chu', ['noi_dung' => 'Ghi chú khi đã tắt thu', 'thong_bao_hoc_vien' => false], $this->admin)->assertStatus(503);
    }

    public function test_support_roles_history_stale_form_duplicates_and_no_financial_side_effects(): void
    {
        $id = $this->sendNotice();
        $input = ['thong_bao_id' => $id, 'tham_chieu' => 'SIM-SUPPORT-001', 'noi_dung' => 'Tôi đã chuyển khoản cần kiểm tra giúp.'];
        $this->api('POST', $this->url().'/ho-tro', $input, $this->otherFile->hocSinh->nguoiDung)->assertNotFound();
        $this->api('POST', $this->url().'/ho-tro', $input, $this->account('STAFF'))->assertNotFound();
        $this->api('POST', $this->url().'/ho-tro', $input, $this->student)->assertCreated();
        $this->api('POST', $this->url().'/ho-tro', $input, $this->staff)->assertConflict();
        $row = $this->api('GET', $this->url().'/ho-tro', [], $this->staff)->assertOk()->json('data.data.0');
        $update = ['phien_ban' => $row['phien_ban'], 'trang_thai' => 'DANG_XU_LY', 'noi_dung' => 'HP đang kiểm tra tham chiếu ngân hàng.'];
        foreach ([$this->staff, $this->student] as $user) $this->api('POST', $this->url().'/ho-tro/'.$row['id'], $update, $user)->assertForbidden();
        $this->api('POST', $this->url().'/ho-tro/'.$row['id'], $update, $this->admin)->assertOk();
        $this->api('POST', $this->url().'/ho-tro/'.$row['id'], $update, $this->admin)->assertConflict();
        $this->api('GET', '/thanh-toan/cong-no?state=HO_TRO', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $row = $this->api('GET', $this->url().'/ho-tro', [], $this->student)->assertOk()->json('data.data.0');
        $this->api('POST', $this->url().'/ho-tro/'.$row['id'], [...$update, 'phien_ban' => $row['phien_ban'], 'trang_thai' => 'DA_GIAI_QUYET'], $this->admin)->assertOk();
        $this->api('GET', $this->url().'/ho-tro', [], $this->student)->assertJsonCount(2, 'data.data.0.lich_su')->assertJsonPath('data.data.0.trang_thai', 'DA_GIAI_QUYET');
        $this->api('GET', '/thanh-toan/cong-no?state=HO_TRO', [], $this->admin)->assertOk()->assertJsonPath('data.total', 0);
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->assertDatabaseCount('giao_dich_sepay', 0);
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertOk();
        $this->api('POST', $this->url().'/ho-tro', $input, $this->staff)->assertCreated();
        $this->file->update(['trang_thai' => 'DA_DONG']);
        $this->api('POST', $this->url().'/ho-tro', $input, $this->student)->assertConflict();
        $this->api('GET', $this->url().'/ho-tro', [], $this->staff)->assertNotFound();
    }

    public function test_debt_and_transaction_filters_and_role_boundaries(): void
    {
        foreach ([$this->staff, $this->student] as $user) {
            $this->api('GET', '/thanh-toan/cong-no', [], $user)->assertForbidden();
            $this->api('GET', '/thanh-toan/giao-dich', [], $user)->assertForbidden();
        }
        $this->api('GET', '/thanh-toan/cong-no?state=CHO_LAP_THONG_BAO', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $this->api('GET', '/thanh-toan/cong-no?q=not-found', [], $this->admin)->assertJsonPath('data.total', 0);
        $id = $this->sendNotice();
        $this->api('GET', '/thanh-toan/cong-no?state=CHO_LAP_THONG_BAO', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->api('GET', '/thanh-toan/cong-no?state=CHO_THANH_TOAN', [], $this->admin)->assertJsonPath('data.total', 1);
        $this->webhook($this->payload($id, ['transferAmount' => 1]))->assertOk();
        $this->api('GET', '/thanh-toan/cong-no?state=CAN_KIEM_TRA', [], $this->admin)->assertJsonPath('data.total', 1);
        $this->api('GET', '/thanh-toan/giao-dich?state=CAN_DOI_SOAT&mode=simulation&q=SIM-BANK', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $this->api('GET', '/thanh-toan/giao-dich?mode=live', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->api('GET', $this->url().'/doi-soat?state=DA_GHI_NHAN', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->api('GET', '/thanh-toan/giao-dich?from=2099-01-01', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->api('GET', '/thanh-toan/giao-dich?to=2099-01-01', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $this->api('GET', '/thanh-toan/giao-dich?from=2026-11-02&to=2026-11-01', [], $this->admin)->assertUnprocessable();
        $json = $this->api('GET', '/thanh-toan/giao-dich', [], $this->admin)->json('data.data.0');
        $this->assertArrayNotHasKey('payload_ma_hoa', $json);
    }

    public function test_support_notification_failure_rolls_back_and_disabled_mode_rejects_requests(): void
    {
        $id = $this->sendNotice();
        $input = ['thong_bao_id' => $id, 'tham_chieu' => 'SIM-ROLLBACK', 'noi_dung' => 'Nhờ kiểm tra giao dịch giả lập.'];
        $before = DB::table('lich_su_thanh_toan')->count();
        DB::unprepared("CREATE TRIGGER fail_support BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->api('POST', $this->url().'/ho-tro', $input, $this->student)->assertStatus(500);
        $this->assertSame($before, DB::table('lich_su_thanh_toan')->count());
        $this->assertDatabaseCount('thu_hop_dong', 0);
        config(['payments.mode' => 'disabled']);
        $this->api('POST', $this->url().'/ho-tro', $input, $this->staff)->assertStatus(503);
    }

    public function test_complete_signing_to_three_installments_zero_debt_and_receipts_in_one_simulation(): void
    {
        // This entire scenario uses SQLite :memory:, fake private files and in-process bank data.
        $this->contract->delete();
        $contracts = '/ho-so-du-hoc/'.$this->file->id.'/hop-dong';
        $pdf = fn () => \Illuminate\Http\UploadedFile::fake()->createWithContent('simulation.pdf', "%PDF-1.4\nHP simulation contract");
        $this->api('POST', $contracts, ['so_hop_dong' => 'FULL-SIMULATION', 'tong_usd' => '4500', 'hop_dong_hien_tai_id' => null,
            'phien_ban' => 0, 'files' => [$pdf()]], $this->admin)->assertCreated();
        $this->contract = HopDong::where('ho_so_du_hoc_id', $this->file->id)->firstOrFail();
        $this->api('POST', $this->url().'/xem-truoc', $this->input(), $this->admin)->assertConflict();
        $this->api('POST', $contracts.'/'.$this->contract->id.'/tep', ['loai' => 'HOC_VIEN_KY', 'phien_ban' => $this->contract->phien_ban, 'files' => [$pdf()]], $this->student)->assertCreated();
        $this->api('POST', $contracts.'/'.$this->contract->id.'/thao-tac', ['thao_tac' => 'DUYET_HOC_VIEN', 'phien_ban' => $this->contract->refresh()->phien_ban], $this->staff)->assertOk();
        $this->api('POST', $contracts.'/'.$this->contract->id.'/tep', ['loai' => 'HAI_BEN_KY', 'phien_ban' => $this->contract->refresh()->phien_ban, 'files' => [$pdf()]], $this->staff)->assertCreated();
        $this->api('POST', $contracts.'/'.$this->contract->id.'/thao-tac', ['thao_tac' => 'XAC_NHAN', 'phien_ban' => $this->contract->refresh()->phien_ban], $this->admin)->assertOk();
        foreach ([1, 2, 3] as $stage) {
            if ($stage > 1) {
                $this->api('POST', $this->url().'/xem-truoc', $this->input($stage), $this->admin)->assertConflict();
                $this->stage($stage === 2 ? 'NHAN_INVOICE' : 'NHAN_VISA')->assertOk();
                $this->api('GET', '/thanh-toan/cong-no?state=CHO_LAP_THONG_BAO', [], $this->admin)->assertJsonPath('data.total', 1);
            }
            $id = $this->sendNotice($stage);
            foreach ([$this->admin, $this->staff, $this->student] as $user) $this->api('GET', $this->url().'/'.$id.'/checkout', [], $user)->assertOk()->assertJsonPath('data.qr_url', null);
            $payload = $this->payload($id);
            \App\Support\XuLySePay::receive([...$payload, 'status_present' => false], json_encode($payload, JSON_THROW_ON_ERROR));
            $this->api('GET', $this->url(), [], $this->student)->assertOk()->assertJsonCount($stage, 'data.khoan_thu')
                ->assertJsonPath('data.cac_dot.'.($stage - 1).'.trang_thai', 'DA_THANH_TOAN');
            $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        }
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.con_lai_usd', '0.00')->assertJsonPath('data.dot_tiep', null)
            ->assertJsonPath('data.khoan_thu.2.bank_reference', 'SIM-BANK-'.$id);
        $this->api('GET', '/thanh-toan/cong-no?state=DA_THU_DU', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $this->api('GET', '/thanh-toan/cong-no?state=CON_NO', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->assertDatabaseCount('thu_hop_dong', 3);
        foreach (DB::table('lich_su_thanh_toan')->whereIn('su_kien', ['THU_THANH_CONG', 'GUI_THONG_BAO'])->get() as $event) {
            $this->assertSame(3, DB::table('thong_bao')->where('lich_su_thanh_toan_id', $event->id)->count());
        }
        $ready = DB::table('lich_su_thanh_toan')->where('su_kien', 'DOT_SAN_SANG')->get();
        $this->assertCount(2, $ready);
        foreach ($ready as $event) $this->assertSame(2, DB::table('thong_bao')->where('lich_su_thanh_toan_id', $event->id)->count());
    }

    public function test_three_installments_require_signed_contract_invoice_visa_and_previous_receipt(): void
    {
        $this->contract->update(['trang_thai' => 'CHO_ADMIN']);
        $this->api('POST', $this->url().'/xem-truoc', $this->input(), $this->admin)->assertConflict();
        $this->contract->update(['trang_thai' => 'HOAN_TAT']);
        $this->milestone('NHAN_VISA');
        $this->api('POST', $this->url().'/xem-truoc', $this->input(3), $this->admin)->assertConflict();
        $first = $this->sendNotice();
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.da_thanh_toan_usd', '0');
        $this->webhook($this->payload($first))->assertOk()->assertExactJson(['success' => true]);
        $this->api('POST', $this->url().'/xem-truoc', $this->input(2), $this->admin)->assertConflict();
        $this->milestone('NHAN_INVOICE');
        $second = $this->sendNotice(2, ['ty_gia' => '26100']);
        $this->webhook($this->payload($second))->assertOk();
        $visa = $this->file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', 'NHAN_VISA'))->first();
        $visa->update(['trang_thai' => 'PROCESSING', 'ngay_hoan_thanh' => null]);
        $this->api('POST', $this->url().'/xem-truoc', $this->input(3), $this->admin)->assertConflict();
        $this->milestone('NHAN_VISA');
        $third = $this->sendNotice(3, ['ty_gia' => '26200']);
        $this->assertSame('2500', (string) DB::table('thong_bao_thanh_toan')->find($third)->usd);
        $this->webhook($this->payload($third))->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 3);
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.da_thanh_toan_usd', '4500')->assertJsonPath('data.con_lai_usd', '0.00');
        $this->assertSame('26000.125', (string) DB::table('thong_bao_thanh_toan')->find($first)->ty_gia);
    }

    public function test_decimal_calculation_rounds_half_up_to_one_vnd(): void
    {
        $this->assertSame('26000125', ThanhToanHp::money('1000', '26000.125'));
        foreach (['26000.000001' => '26000000', '26000.000499' => '26000000', '26000.000500' => '26000001',
            '26000.000501' => '26000001', '26000.999999' => '26001000'] as $rate => $expected) {
            $this->assertSame($expected, ThanhToanHp::money('1000', $rate));
            $this->api('POST', $this->url().'/xem-truoc', $this->input(1, ['ty_gia' => $rate]), $this->admin)
                ->assertOk()->assertJsonPath('data.vnd', $expected);
        }
        foreach (['2000', '1999', '4500.50'] as $total) {
            $this->contract->update(['tong_usd' => $total]);
            $this->api('POST', $this->url().'/xem-truoc', $this->input(), $this->admin)->assertUnprocessable();
        }
        $this->assertDatabaseCount('thong_bao_thanh_toan', 0);
    }

    public function test_rounded_quote_is_frozen_and_only_exact_rounded_transfer_credits(): void
    {
        $id = $this->sendNotice(1, ['ty_gia' => '26000.000500']);
        $this->assertSame('26000001', (string) DB::table('thong_bao_thanh_toan')->find($id)->vnd);
        foreach ([$this->admin, $this->staff, $this->student] as $user) {
            $this->api('GET', $this->url().'/'.$id.'/checkout', [], $user)->assertOk()->assertJsonPath('data.vnd', '26000001');
        }
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->webhook($this->payload($id))->assertOk();
        $this->assertDatabaseHas('thu_hop_dong', ['vnd' => '26000001', 'usd' => '1000']);
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    public function test_rounding_limits_and_client_preview_cannot_change_notice_amount(): void
    {
        foreach (['0', '0.999499', '499000.000500', '26000.1234567'] as $rate) {
            $this->api('POST', $this->url().'/xem-truoc', $this->input(1, ['ty_gia' => $rate]), $this->admin)->assertUnprocessable();
        }
        $this->assertSame('1000', ThanhToanHp::money('1000', '0.999500'));
        $this->assertSame('499000000', ThanhToanHp::money('1000', '499000.000499'));
        $this->api('POST', $this->url().'/gui', $this->input(1, ['ty_gia' => '26000.000500',
            'vnd_da_xem' => '26000000', 'tai_khoan_da_xem' => '000000000000']), $this->admin)->assertConflict();
        $this->assertDatabaseCount('thong_bao_thanh_toan', 0);
    }

    public function test_optional_extracted_code_uses_only_unambiguous_content(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['code' => null]))->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    public function test_sandbox_cannot_emit_a_real_bank_qr(): void
    {
        config(['payments.mode' => 'sandbox']);
        $id = $this->sendNotice();
        $qr = $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertOk()->json('data');
        $this->assertNull($qr['qr_url']);
        $this->assertStringStartsWith('HP-SEPAY-SIMULATION:', $qr['qr_text']);
    }

    public function test_bank_time_before_notice_or_in_future_never_credits(): void
    {
        $id = $this->sendNotice();
        foreach ([now('Asia/Ho_Chi_Minh')->subMinute(), now('Asia/Ho_Chi_Minh')->addMinutes(6)] as $i => $date) {
            DB::table('thong_bao_thanh_toan')->where('id', $id)->update(['trang_thai' => 'CHO_THANH_TOAN']);
            $this->webhook($this->payload($id, ['id' => 777 + $i, 'referenceCode' => 'TIME-'.$i,
                'transactionDate' => $date->format('Y-m-d H:i:s')]))->assertOk();
        }
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'TRANSACTION_BEFORE_NOTICE']);
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'FUTURE_TRANSACTION']);
        $this->assertDatabaseHas('thong_bao_thanh_toan', ['id' => $id, 'trang_thai' => 'CAN_KIEM_TRA']);
    }

    public function test_milestone_revoked_and_float_payload_never_credit(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['transferAmount' => '26000125.0']))->assertUnprocessable();
        $this->webhook($this->payload($id, ['transferAmount' => 26000125.0]))->assertUnprocessable();
        $this->contract->update(['trang_thai' => 'CHO_ADMIN']);
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        $this->webhook($this->payload($id))->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'MILESTONE_NO_LONGER_VALID']);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_changed_receiver_revokes_checkout_and_polling_payability(): void
    {
        $id = $this->sendNotice();
        $this->api('GET', $this->url(), [], $this->student)->assertOk()->assertJsonPath('data.items.0.co_the_thanh_toan', true);
        config(['payments.account_number' => '000000000001']);
        $this->api('GET', $this->url(), [], $this->student)->assertOk()->assertJsonPath('data.items.0.co_the_thanh_toan', false);
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_incomplete_configuration_revokes_polling_payability_and_collection(): void
    {
        $id = $this->sendNotice();
        $original = config('payments');
        foreach ([['webhook_secret' => ''], ['webhook_secret' => str_repeat('x', 31)],
            ['account_number' => 'invalid'], ['account_name' => '   ']] as $invalid) {
            config(['payments' => [...$original, ...$invalid]]);
            $this->api('GET', $this->url(), [], $this->student)->assertOk()
                ->assertJsonPath('data.san_sang', true)->assertJsonPath('data.enabled', false)
                ->assertJsonPath('data.items.0.co_the_thanh_toan', false);
            $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertStatus(503);
            $this->api('POST', $this->url().'/gui', $this->input(), $this->admin)->assertStatus(503);
            $this->webhook($this->payload($id))->assertStatus(503);
        }
        config(['payments' => $original]);
        $this->api('GET', $this->url(), [], $this->student)->assertOk()
            ->assertJsonPath('data.enabled', true)->assertJsonPath('data.items.0.co_the_thanh_toan', true);
        $this->assertDatabaseCount('thong_bao_thanh_toan', 1);
        $this->assertDatabaseCount('giao_dich_sepay', 0);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_missing_notice_table_reports_schema_not_ready(): void
    {
        Schema::rename('thong_bao_thanh_toan', 'notice_unavailable');
        $this->api('GET', $this->url(), [], $this->student)->assertOk()->assertJsonPath('data.san_sang', false);
        $this->api('POST', $this->url().'/xem-truoc', $this->input(), $this->admin)->assertStatus(503);
        $this->postJson('/api/webhooks/sepay')->assertStatus(401); // Unsigned requests fail authentication before payment readiness.
    }

    public function test_modified_raw_body_fails_signature_before_writes(): void
    {
        $id = $this->sendNotice();
        $payload = $this->payload($id);
        $raw = json_encode($payload, JSON_THROW_ON_ERROR);
        $timestamp = (string) now()->timestamp;
        $signature = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$raw, config('payments.webhook_secret'));
        $this->call('POST', '/api/webhooks/sepay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_SEPAY_TIMESTAMP' => $timestamp, 'HTTP_X_SEPAY_SIGNATURE' => $signature], $raw.' ')->assertUnauthorized();
        $this->assertDatabaseCount('giao_dich_sepay', 0);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_forged_modified_expired_and_future_signature_are_rejected_without_writes(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id), false)->assertUnauthorized();
        $this->webhook($this->payload($id), true, 301)->assertUnauthorized();
        $this->webhook($this->payload($id), true, -301)->assertUnauthorized();
        $this->postJson('/api/webhooks/sepay', $this->payload($id))->assertUnauthorized();
        $this->assertDatabaseCount('giao_dich_sepay', 0);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_duplicate_id_and_bank_reference_cannot_credit_twice(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->webhook($p)->assertOk();
        $events = DB::table('lich_su_thanh_toan')->count();
        $this->webhook(array_reverse($p, true))->assertOk();
        $this->assertDatabaseCount('giao_dich_sepay', 1);
        $this->assertSame($events, DB::table('lich_su_thanh_toan')->count());
        $this->webhook([...$p, 'id' => 99999])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['provider_id' => '99999', 'ly_do' => 'DUPLICATE_BANK_REFERENCE']);
        $this->assertDatabaseCount('thu_hop_dong', 1);
        $this->assertSame('1000', ThanhToanHp::paid($this->contract->id));
    }

    public function test_same_provider_id_with_changed_payload_is_reviewed_without_reversing_receipt(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->webhook($p)->assertOk();
        $this->webhook([...$p, 'transferAmount' => $p['transferAmount'] + 1])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'PROVIDER_ID_CONFLICT', 'trang_thai' => 'CAN_DOI_SOAT']);
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    public function test_underpayment_and_overpayment_require_reconciliation_not_partial_credit(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->webhook([...$p, 'transferAmount' => $p['transferAmount'] - 1])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'AMOUNT_MISMATCH']);
        $this->assertDatabaseHas('thong_bao_thanh_toan', ['id' => $id, 'trang_thai' => 'CAN_KIEM_TRA']);
        $this->webhook([...$p, 'id' => 888, 'referenceCode' => 'EXTRA', 'transferAmount' => $p['transferAmount'] + 1])->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
    }

    public function test_unknown_or_ambiguous_codes_do_not_match_a_different_installment(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->webhook([...$p, 'code' => 'WRONG', 'content' => 'WRONG'])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['thong_bao_thanh_toan_id' => null, 'ly_do' => 'UNKNOWN_PAYMENT_CODE']);
        $this->webhook([...$p, 'id' => 888, 'referenceCode' => 'SECOND', 'content' => $p['content'].' HPTAAAAAAAAAAAAAAAAAAAA'])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'AMBIGUOUS_OR_MISSING_CODE']);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_wrong_account_bank_direction_and_optional_status_are_not_accepted(): void
    {
        $id = $this->sendNotice();
        foreach ([['accountNumber' => '123456789'], ['gateway' => 'OtherBank'], ['transferType' => 'out'], ['status' => 'pending'], ['referenceCode' => ''], ['subAccount' => 'VA001']] as $i => $extra) {
            $this->webhook($this->payload($id, ['id' => 90000 + $i, 'referenceCode' => 'WRONG-'.$i, ...$extra]))->assertOk();
        }
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->assertSame(6, DB::table('giao_dich_sepay')->where('trang_thai', 'CAN_DOI_SOAT')->count());
    }

    public function test_late_delivery_for_active_notice_is_accepted_but_old_replaced_code_is_reviewed(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->travel(2)->days();
        $this->webhook($p)->assertOk(); // Fresh delivery signature, historical bank timestamp.
        $this->assertDatabaseCount('thu_hop_dong', 1);
        $this->milestone('NHAN_INVOICE');
        $second = $this->sendNotice(2);
        $old = $this->payload($second);
        $replacement = $this->sendNotice(2, ['thay_the_id' => $second, 'ly_do' => 'Sửa tỷ giá trước khi thu', 'ty_gia' => '27000']);
        $this->webhook($old)->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'NOTICE_NOT_PAYABLE']);
        $this->assertDatabaseHas('thong_bao_thanh_toan', ['id' => $replacement, 'trang_thai' => 'CAN_KIEM_TRA']);
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    public function test_privileges_checkout_uses_server_snapshot_and_never_exposes_secrets(): void
    {
        $id = $this->sendNotice();
        foreach ([$this->student, $this->staff] as $actor) {
            $this->api('POST', $this->url().'/gui', $this->input(), $actor)->assertForbidden();
            $this->api('GET', $this->url().'/doi-soat', [], $actor)->assertForbidden();
        }
        foreach ([$this->account('STAFF'), $this->account('STUDENT')] as $actor) {
            $this->api('GET', $this->url(), [], $actor)->assertNotFound();
            $this->api('GET', $this->url().'/'.$id.'/checkout', [], $actor)->assertNotFound();
        }
        $data = $this->api('GET', $this->url().'/'.$id.'/checkout?vnd=1', [], $this->student)->assertOk()->json('data');
        $this->assertSame('26000125', $data['vnd']);
        $this->assertStringStartsWith('HP-SEPAY-SIMULATION:', $data['qr_text']);
        $this->assertNull($data['qr_url']);
        $this->assertStringNotContainsString(config('payments.webhook_secret'), json_encode($data));
        $this->api('POST', $this->url().'/'.$id.'/confirm', [], $this->student)->assertNotFound();
    }

    public function test_admin_reconciliation_records_notes_and_notification_without_credit(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['transferAmount' => 1]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->first();
        $url = $this->url().'/doi-soat/'.$tx->id.'/ghi-chu';
        $this->api('POST', $url, ['noi_dung' => 'Đang đối chiếu với ngân hàng', 'thong_bao_hoc_vien' => true], $this->staff)->assertForbidden();
        $this->api('POST', $url, ['noi_dung' => 'Đang đối chiếu với ngân hàng', 'thong_bao_hoc_vien' => true], $this->admin)->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->api('GET', '/ho-so-du-hoc/'.$this->file->id.'/nhat-ky', [], $this->student)->assertOk()->assertJsonFragment(['noi_dung' => 'Đang đối chiếu với ngân hàng']);
        $response = $this->api('GET', $this->url().'/doi-soat', [], $this->admin)->assertOk()->getContent();
        $this->assertStringNotContainsString('payload_ma_hoa', $response);
    }

    public function test_default_and_live_modes_are_fail_closed(): void
    {
        config(['payments.mode' => 'disabled']);
        $this->postJson('/api/webhooks/sepay')->assertStatus(401); // Unsigned requests fail authentication before payment readiness.
        config(['payments.mode' => 'live', 'payments.live_approved' => false]);
        $this->postJson('/api/webhooks/sepay')->assertStatus(401); // Unsigned requests fail authentication before payment readiness.
        config(['payments.live_approved' => true]); // testing is still not production
        $this->postJson('/api/webhooks/sepay')->assertStatus(401); // Unsigned requests fail authentication before payment readiness.
        $this->assertDatabaseCount('giao_dich_sepay', 0);
    }

    public function test_unapproved_live_and_disabled_mode_keep_views_available_but_block_collection(): void
    {
        $id = $this->sendNotice();
        $environment = app()['env'];
        try {
            foreach ([['production', 'disabled', false], ['production', 'disabled', true],
                ['production', 'live', false], ['testing', 'live', true],
                ['production', 'sandbox', false], ['production', 'simulation', false]] as [$env, $mode, $approved]) {
                app()['env'] = $env;
                config(['payments.mode' => $mode, 'payments.live_approved' => $approved]);
                foreach ([$this->admin, $this->staff, $this->student] as $user) {
                    $this->api('GET', $this->url(), [], $user)->assertOk()
                        ->assertJsonPath('data.san_sang', true)->assertJsonPath('data.enabled', false)
                        ->assertJsonPath('data.items.0.co_the_thanh_toan', false);
                    $this->api('GET', $this->url().'/'.$id.'/checkout', [], $user)->assertStatus(503);
                }
                $spoofed = [...$this->input(), 'mode' => 'live', 'live_approved' => true,
                    'HP_PAYMENTS_MODE' => 'live', 'HP_PAYMENTS_LIVE_APPROVED' => true];
                foreach (['xem-truoc', 'gui'] as $action) {
                    $this->api('POST', $this->url().'/'.$action, $spoofed, $this->student)->assertForbidden();
                    $this->api('POST', $this->url().'/'.$action, $spoofed, $this->admin)->assertStatus(503);
                }
                $this->webhook($this->payload($id))->assertStatus(503);
            }
            config(['payments.mode' => 'disabled', 'payments.webhook_secret' => '',
                'payments.account_number' => '', 'payments.account_name' => '']);
            $this->api('GET', $this->url(), [], $this->student)->assertOk()->assertJsonPath('data.enabled', false);
            $this->assertDatabaseCount('thong_bao_thanh_toan', 1);
            $this->assertDatabaseCount('giao_dich_sepay', 0);
            $this->assertDatabaseCount('thu_hop_dong', 0);
        } finally {
            app()['env'] = $environment;
        }
    }

    public function test_notification_failure_rolls_back_receipt_and_retry_is_safe(): void
    {
        $id = $this->sendNotice();
        DB::unprepared("CREATE TRIGGER fail_payment_notice BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $this->webhook($this->payload($id))->assertStatus(503);
        $this->assertDatabaseCount('giao_dich_sepay', 0);
        $this->assertDatabaseCount('thu_hop_dong', 0);
        DB::unprepared('DROP TRIGGER fail_payment_notice');
        $this->webhook($this->payload($id))->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    private function resolution(int $notice, int $transaction, string $action, array $extra = [], $actor = null)
    {
        return $this->api('POST', $this->url().'/doi-soat/'.$transaction.'/xu-ly', [
            'thong_bao_id' => $notice, 'thao_tac' => $action,
            'phien_ban' => (int) DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id', $transaction)->max('id'),
            'bang_chung' => 'Chứng từ fixture đã xác minh', 'noi_dung' => 'Đã kiểm tra thông tin ngân hàng fixture', 'xac_nhan' => true,
            ...$extra,
        ], $actor ?? $this->admin);
    }

    private function missingRequest(int $notice, string $action = 'CHO_GUI_LAI', array $extra = [], $actor = null)
    {
        return $this->api('POST', $this->url().'/'.$notice.'/webhook-that-lac', [
            'thao_tac' => $action, 'phien_ban' => DoiSoatThanhToan::revision($notice), 'bank_reference' => 'SIM-BANK-'.$notice,
            'bang_chung' => 'Tra soát fixture tại ngân hàng', 'noi_dung' => 'Yêu cầu kiểm tra webhook thử nghiệm', 'xac_nhan' => true,
            ...$extra,
        ], $actor ?? $this->admin);
    }

    public function test_unknown_transfer_can_be_linked_and_exact_amount_confirmed_once_with_audit(): void
    {
        $id = $this->sendNotice();
        $payload = $this->payload($id, ['code' => null, 'content' => 'sai noi dung']);
        $this->webhook($payload)->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $raw = $tx->payload_ma_hoa;
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $this->resolution($id, $tx->id, 'LIEN_KET')->assertOk();
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertOk();
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $this->webhook($payload)->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
        $this->assertDatabaseHas('thu_hop_dong', ['phuong_thuc' => 'SEPAY_DOI_SOAT', 'usd' => '1000']);
        $this->assertSame($raw, DB::table('giao_dich_sepay')->find($tx->id)->payload_ma_hoa);
        $this->assertDatabaseHas('lich_su_thanh_toan', ['su_kien' => 'DOI_SOAT_XAC_NHAN', 'nguoi_thuc_hien_id' => $this->admin->id]);
        $this->api('GET', $this->url().'/doi-soat', [], $this->admin)->assertOk()->assertJsonPath('data.data.0.lich_su.1.su_kien', 'DOI_SOAT_LIEN_KET');
    }

    public function test_full_refund_of_underpayment_is_audited_without_credit_and_reopens_notice(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id, ['transferAmount' => 100]);
        $this->webhook($p)->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $refund = ['vnd_hoan' => '100', 'ma_hoan_tien' => 'REFUND-FIXTURE-001'];
        $this->resolution($id, $tx->id, 'HOAN_TOAN_BO', [...$refund, 'vnd_hoan' => '99'])->assertConflict();
        $this->resolution($id, $tx->id, 'HOAN_TOAN_BO', $refund)->assertOk();
        $this->api('GET', '/thanh-toan/giao-dich?state=DA_HOAN', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1)->assertJsonPath('data.data.0.da_hoan_toan_bo', true);
        $this->api('GET', '/thanh-toan/giao-dich?state=CAN_DOI_SOAT', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->resolution($id, $tx->id, 'HOAN_TOAN_BO', $refund)->assertConflict();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.items.0.co_the_thanh_toan', true);
        $this->api('GET', $this->url(), [], $this->admin)->assertJsonPath('data.items.0.co_the_dieu_chinh', false)
            ->assertJsonPath('data.cac_dot.0.co_the_dieu_chinh', false);
        $this->api('POST', $this->url().'/xem-truoc', $this->input(1, ['thay_the_id' => $id, 'ly_do' => 'Không thay snapshot sau hoàn tiền']), $this->admin)->assertConflict();
        $this->webhook($p)->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->webhook($this->payload($id, ['id' => 99771, 'referenceCode' => 'NEW-EXACT']))->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    public function test_overpayments_and_other_unresolved_transfers_keep_notice_locked(): void
    {
        $id = $this->sendNotice();
        foreach ([50000000, 50000001] as $i => $vnd) {
            $this->webhook($this->payload($id, ['id' => 99100 + $i, 'referenceCode' => 'EXCESS-'.$i, 'transferAmount' => $vnd]))->assertOk();
        }
        [$a, $b] = DB::table('giao_dich_sepay')->orderBy('id')->get()->all();
        $this->resolution($id, $a->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '50000000', 'ma_hoan_tien' => 'REFUND-A'])->assertOk();
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        $this->resolution($id, $b->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '50000001', 'ma_hoan_tien' => 'REFUND-A'])->assertConflict();
        $this->resolution($id, $b->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '50000001', 'ma_hoan_tien' => 'REFUND-B'])->assertOk();
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.items.0.co_the_thanh_toan', true);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_resolution_checks_privileges_disabled_mode_version_confirmation_and_evidence(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['content' => 'wrong', 'code' => null]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        foreach ([$this->staff, $this->student] as $user) {
            $this->resolution($id, $tx->id, 'LIEN_KET', [], $user)->assertForbidden();
            $this->missingRequest($id, actor: $user)->assertForbidden();
        }
        $this->resolution($id, $tx->id, 'LIEN_KET', ['phien_ban' => 0])->assertConflict();
        $this->resolution($id, $tx->id, 'LIEN_KET', ['xac_nhan' => false])->assertUnprocessable();
        $this->resolution($id, $tx->id, 'LIEN_KET', ['bang_chung' => ''])->assertUnprocessable();
        config(['payments.mode' => 'disabled']);
        $this->resolution($id, $tx->id, 'LIEN_KET')->assertStatus(503);
        $this->missingRequest($id)->assertStatus(503);
        $this->assertNull(DB::table('giao_dich_sepay')->sole()->thong_bao_thanh_toan_id);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_wrong_code_cannot_bypass_amount_milestone_or_move_between_dossiers(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['content' => 'wrong', 'code' => null, 'transferAmount' => 1]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->resolution($id, $tx->id, 'LIEN_KET')->assertOk();
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $this->api('POST', '/ho-so-du-hoc/'.$this->otherFile->id.'/thanh-toan/doi-soat/'.$tx->id.'/xu-ly', [
            'thao_tac' => 'LIEN_KET', 'thong_bao_id' => $id, 'phien_ban' => 0, 'xac_nhan' => true,
            'noi_dung' => 'Thử gán hồ sơ không đúng', 'bang_chung' => 'Chứng từ fixture không đúng',
        ], $this->admin)->assertNotFound();
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_manual_exact_resolution_rechecks_contract_and_bank_time(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['content' => 'wrong', 'code' => null]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->resolution($id, $tx->id, 'LIEN_KET')->assertOk();
        $this->contract->update(['trang_thai' => 'CHO_ADMIN']);
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $this->contract->update(['trang_thai' => 'HOAN_TAT']);
        DB::table('giao_dich_sepay')->where('id', $tx->id)->update(['giao_dich_luc' => now()->subDays(2)]);
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_missing_webhook_freezes_qr_and_only_fresh_signed_matching_delivery_credits(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->missingRequest($id)->assertOk();
        $this->missingRequest($id)->assertConflict();
        $this->api('GET', '/thanh-toan/cong-no?state=CHO_WEBHOOK', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $this->api('POST', $this->url().'/xem-truoc', $this->input(1, ['thay_the_id' => $id, 'ly_do' => 'Không thay khi đang tìm webhook']), $this->admin)->assertConflict();
        $this->api('GET', $this->url(), [], $this->admin)->assertJsonPath('data.items.0.lich_su_doi_soat.0.su_kien', 'CHO_WEBHOOK_GUI_LAI');
        foreach ([$this->staff, $this->student] as $user) {
            $this->api('GET', $this->url(), [], $user)->assertJsonMissingPath('data.items.0.lich_su_doi_soat');
        }
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.items.0.cho_webhook', true)->assertJsonPath('data.items.0.co_the_thanh_toan', false);
        $this->webhook($p, age: 301)->assertUnauthorized();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->travel(2)->days();
        $this->webhook($p)->assertOk();
        $this->webhook($p)->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
        $this->assertNull(DoiSoatThanhToan::missing($id));
        $this->api('GET', '/thanh-toan/cong-no?state=CHO_WEBHOOK', [], $this->admin)->assertOk()->assertJsonPath('data.total', 0);
        $this->missingRequest($id, 'DONG_YEU_CAU')->assertConflict();
    }

    public function test_missing_webhook_wrong_reference_requires_review_and_close_does_not_credit(): void
    {
        $id = $this->sendNotice();
        $this->missingRequest($id)->assertOk();
        $this->webhook($this->payload($id, ['referenceCode' => 'DIFFERENT']))->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->missingRequest($id, 'DONG_YEU_CAU')->assertOk();
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
    }

    public function test_missing_case_can_close_without_credit_and_requires_fresh_version(): void
    {
        $id = $this->sendNotice();
        $old = DoiSoatThanhToan::revision($id);
        $this->missingRequest($id)->assertOk();
        $this->missingRequest($id, 'DONG_YEU_CAU', ['phien_ban' => $old])->assertConflict();
        $this->missingRequest($id, 'DONG_YEU_CAU')->assertOk();
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.items.0.co_the_thanh_toan', true);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_unknown_transaction_cannot_notify_arbitrary_student_before_linking(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['content' => 'wrong', 'code' => null]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->api('POST', $this->url().'/doi-soat/'.$tx->id.'/ghi-chu', [
            'noi_dung' => 'Nội dung chưa xác định hồ sơ', 'thong_bao_hoc_vien' => true,
        ], $this->admin)->assertConflict();
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_resolution_notification_failure_is_atomic(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id, ['transferAmount' => 100]))->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        DB::unprepared("CREATE TRIGGER fail_resolution BEFORE INSERT ON thong_bao BEGIN SELECT RAISE(ABORT, 'fixture failure'); END");
        $before = DB::table('lich_su_thanh_toan')->count();
        $this->resolution($id, $tx->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '100', 'ma_hoan_tien' => 'REFUND-FAIL'])->assertStatus(500);
        $this->assertSame($before, DB::table('lich_su_thanh_toan')->count());
        $this->assertTrue(DoiSoatThanhToan::pendingFor(DB::table('thong_bao_thanh_toan')->find($id)));
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_extra_transfer_can_be_refunded_without_altering_an_existing_receipt(): void
    {
        $id = $this->sendNotice();
        $this->webhook($this->payload($id))->assertOk();
        $receipt = (array) DB::table('thu_hop_dong')->sole();
        $this->webhook($this->payload($id, ['id' => 999001, 'referenceCode' => 'EXTRA-NEW', 'transferAmount' => 12345]))->assertOk();
        $extra = DB::table('giao_dich_sepay')->where('provider_id', '999001')->sole();
        $this->resolution($id, $extra->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '12345', 'ma_hoan_tien' => 'REFUND-EXTRA'])->assertOk();
        $this->assertSame($receipt, (array) DB::table('thu_hop_dong')->sole());
        $this->assertDatabaseHas('thong_bao_thanh_toan', ['id' => $id, 'trang_thai' => 'DA_THANH_TOAN']);
        $this->assertSame('1000', ThanhToanHp::paid($this->contract->id));
    }

    public function test_bank_or_provider_conflicts_cannot_be_cleared_by_manual_resolution(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id, ['transferAmount' => 100]);
        $this->webhook($p)->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->webhook([...$p, 'transferAmount' => 101])->assertOk();
        $this->api('GET', '/thanh-toan/giao-dich?state=DA_HOAN', [], $this->admin)->assertJsonPath('data.total', 0);
        $this->api('GET', '/thanh-toan/giao-dich?state=CAN_DOI_SOAT', [], $this->admin)->assertJsonPath('data.total', 1);
        $this->resolution($id, $tx->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '100', 'ma_hoan_tien' => 'REFUND-CONFLICT'])->assertConflict();
        $this->resolution($id, $tx->id, 'XAC_NHAN_DUNG_TIEN')->assertConflict();
        $this->webhook($this->payload($id, ['id' => 999002, 'referenceCode' => 'WRONG-BANK', 'gateway' => 'OtherBank']))->assertOk();
        $wrong = DB::table('giao_dich_sepay')->where('provider_id', '999002')->sole();
        $this->resolution($id, $wrong->id, 'HOAN_TOAN_BO', ['vnd_hoan' => (string) $wrong->vnd, 'ma_hoan_tien' => 'REFUND-WRONG'])->assertConflict();
        $this->assertDatabaseCount('thu_hop_dong', 0);
        $this->assertSame(0, DB::table('lich_su_thanh_toan')->where('su_kien', 'DOI_SOAT_HOAN_TOAN_BO')->count());
    }

    public function test_provider_conflict_after_refund_reopens_review_without_credit(): void
    {
        $id = $this->sendNotice();
        $p = $this->payload($id, ['transferAmount' => 100]);
        $this->webhook($p)->assertOk();
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->resolution($id, $tx->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '100', 'ma_hoan_tien' => 'REFUND-ONCE'])->assertOk();
        $this->webhook([...$p, 'transferAmount' => 101])->assertOk();
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.items.0.co_the_thanh_toan', false);
        $this->api('GET', $this->url().'/'.$id.'/checkout', [], $this->student)->assertConflict();
        $this->webhook($this->payload($id, ['id' => 999003, 'referenceCode' => 'AFTER-CONFLICT']))->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['provider_id' => '999003', 'ly_do' => 'UNRESOLVED_TRANSACTIONS']);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_refunding_old_replaced_notice_releases_current_version_only(): void
    {
        $old = $this->sendNotice();
        $p = $this->payload($old, ['transferAmount' => 100]);
        $current = $this->sendNotice(1, ['thay_the_id' => $old, 'ly_do' => 'Cập nhật tỷ giá fixture']);
        $this->webhook($p)->assertOk();
        $this->api('GET', '/thanh-toan/cong-no?state=CAN_KIEM_TRA', [], $this->admin)->assertOk()->assertJsonPath('data.total', 1);
        $tx = DB::table('giao_dich_sepay')->sole();
        $this->resolution($old, $tx->id, 'HOAN_TOAN_BO', ['vnd_hoan' => '100', 'ma_hoan_tien' => 'REFUND-OLD'])->assertOk();
        $this->assertDatabaseHas('thong_bao_thanh_toan', ['id' => $old, 'trang_thai' => 'DA_THAY_THE']);
        $this->assertDatabaseHas('thong_bao_thanh_toan', ['id' => $current, 'trang_thai' => 'CHO_THANH_TOAN']);
        $this->api('GET', $this->url().'/'.$old.'/checkout', [], $this->student)->assertConflict();
        $this->api('GET', $this->url().'/'.$current.'/checkout', [], $this->student)->assertOk();
    }

    private function apiKeyWebhook(array $payload, ?string $authorization = null)
    {
        return $this->call('POST', '/api/webhooks/sepay', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_AUTHORIZATION' => $authorization ?? 'Apikey '.str_repeat('sandbox-fixture-', 4)], json_encode($payload, JSON_THROW_ON_ERROR));
    }

    public function test_sepay_api_key_accepts_documented_header_without_custom_hmac_headers(): void
    {
        config(['payments.webhook_auth' => 'api_key', 'payments.webhook_api_key' => str_repeat('sandbox-fixture-', 4), 'payments.webhook_secret' => '']);
        $id = $this->sendNotice();
        $p = $this->payload($id, ['subAccount' => null, 'description' => 'SePay Test Mode', 'accumulated' => 0]);
        $this->apiKeyWebhook($p)->assertOk()->assertExactJson(['success' => true]);
        $this->apiKeyWebhook($p)->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
        $this->assertDatabaseCount('giao_dich_sepay', 1);
        $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.items.0.trang_thai', 'DA_THANH_TOAN');
    }

    public function test_api_key_auth_rejects_missing_wrong_and_bearer_credentials_without_writes(): void
    {
        config(['payments.webhook_auth' => 'api_key', 'payments.webhook_api_key' => str_repeat('sandbox-fixture-', 4)]);
        $id = $this->sendNotice();
        foreach (['', 'Apikey wrong', 'Apikey '.str_repeat('wrong', 10), 'Bearer '.config('payments.webhook_api_key'),
            'Apikey  '.config('payments.webhook_api_key')] as $bad) {
            $this->apiKeyWebhook($this->payload($id), $bad)->assertUnauthorized();
        }
        $this->assertDatabaseCount('giao_dich_sepay', 0);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_auth_method_never_falls_back_to_the_other_header_family(): void
    {
        $id = $this->sendNotice();
        config(['payments.webhook_api_key' => str_repeat('sandbox-fixture-', 4), 'payments.webhook_auth' => 'hmac']);
        $this->apiKeyWebhook($this->payload($id))->assertUnauthorized();
        config(['payments.webhook_auth' => 'api_key']);
        $this->webhook($this->payload($id))->assertUnauthorized();
        $this->assertDatabaseCount('giao_dich_sepay', 0);
    }

    public function test_api_key_readiness_requires_key_and_cannot_be_selected_for_live(): void
    {
        $id = $this->sendNotice();
        foreach (['', 'short', str_repeat('x', 300), str_repeat('x', 40).' space'] as $invalid) {
            config(['payments.webhook_auth' => 'api_key', 'payments.webhook_api_key' => $invalid]);
            $this->apiKeyWebhook($this->payload($id))->assertStatus(503);
            $this->api('GET', $this->url(), [], $this->student)->assertJsonPath('data.enabled', false);
        }
        config(['payments.webhook_api_key' => str_repeat('sandbox-fixture-', 4), 'payments.mode' => 'live']);
        $this->assertFalse(\App\Support\XacThucSePay::configured());
        $this->apiKeyWebhook($this->payload($id))->assertStatus(503);
        config(['payments.mode' => 'simulation', 'payments.webhook_auth' => 'none']);
        $this->apiKeyWebhook($this->payload($id))->assertStatus(503);
        $this->assertDatabaseCount('giao_dich_sepay', 0);
    }

    public function test_api_key_cannot_bypass_amount_account_and_provider_conflict_checks(): void
    {
        config(['payments.webhook_auth' => 'api_key', 'payments.webhook_api_key' => str_repeat('sandbox-fixture-', 4)]);
        $id = $this->sendNotice();
        $p = $this->payload($id, ['transferAmount' => 1]);
        $this->apiKeyWebhook($p)->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'AMOUNT_MISMATCH']);
        $this->apiKeyWebhook([...$p, 'transferAmount' => 2])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'PROVIDER_ID_CONFLICT']);
        $this->apiKeyWebhook([...$p, 'id' => 12345678, 'referenceCode' => 'WRONG-ACCOUNT', 'accountNumber' => '123456789'])->assertOk();
        $this->assertDatabaseHas('giao_dich_sepay', ['ly_do' => 'WRONG_ACCOUNT']);
        $this->assertDatabaseCount('thu_hop_dong', 0);
    }

    public function test_api_key_replay_of_delayed_webhook_preserves_one_receipt(): void
    {
        config(['payments.webhook_auth' => 'api_key', 'payments.webhook_api_key' => str_repeat('sandbox-fixture-', 4)]);
        $id = $this->sendNotice();
        $p = $this->payload($id);
        $this->missingRequest($id)->assertOk();
        $this->travel(2)->days();
        // API Key has no signed delivery timestamp: deduplication remains permanent.
        $this->apiKeyWebhook($p)->assertOk();
        $this->apiKeyWebhook($p)->assertOk();
        $this->assertDatabaseCount('thu_hop_dong', 1);
        $this->assertNull(DoiSoatThanhToan::missing($id));
    }
}
