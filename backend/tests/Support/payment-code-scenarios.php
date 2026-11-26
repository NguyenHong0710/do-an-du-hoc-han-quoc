<?php

// Included only after payment-mariadb.php verifies isolated server identity and schema.
use App\Http\Controllers\SePayWebhookController;
use App\Http\Controllers\ThanhToanController;
use App\Models\HopDong;
use App\Models\NguoiDung;
use App\Support\MaThanhToanHp;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

checkPaymentTest(defined('PAYMENT_TEST_PORT') && PAYMENT_TEST_PORT === 54330, 'Isolated runner required.');
$results = [];
$generator = new MaThanhToanHp;
foreach (['simulation' => 'HPT', 'sandbox' => 'HPT', 'live' => 'HPL'] as $mode => $prefix) {
    for ($i = 0; $i < 50; $i++) {
        checkPaymentTest((bool) preg_match('/^'.$prefix.'[0-9]{8}$/D', $generator->generate($mode)), 'Invalid new code format.');
    }
}
$results['new_format_all_modes'] = 'PASS';

class ScriptedPaymentCodes extends MaThanhToanHp
{
    public int $calls = 0;

    public function __construct(private array $codes) {}

    public function generate(string $mode): string
    {
        return $this->codes[min($this->calls++, count($this->codes) - 1)];
    }
}

$newContract = function (): HopDong {
    $fileId = DB::table('ho_so_du_hoc')->insertGetId(['hoc_sinh_id' => 1, 'trang_thai' => 'DANG_XU_LY']);

    return HopDong::create(['ho_so_du_hoc_id' => $fileId, 'luot_ky' => 1, 'so_hop_dong' => 'CODE-TEST-'.$fileId,
        'tong_usd' => '4500', 'trang_thai' => 'HOAN_TAT', 'phien_ban' => 1, 'nguoi_tao_id' => 1,
        'nguoi_xac_nhan_id' => 1, 'hoan_tat_luc' => now()->subDays(3)]);
};
$attributes = function (HopDong $contract, array $extra = []) use ($notice): array {
    return [...$notice, 'hop_dong_id' => $contract->id, ...$extra];
};
$request = function (array $data = [], int $user = 1): Request {
    $r = Request::create('/test-only', 'POST', $data);
    $r->setUserResolver(fn () => NguoiDung::findOrFail($user));

    return $r;
};
$controller = new ThanhToanController;
$send = function (HopDong $contract, ?int $replacement = null) use ($controller, $request): int {
    $input = ['hop_dong_id' => $contract->id, 'dot' => 1, 'ty_gia' => '26000.000500',
        'nguon_ty_gia' => 'Fixture only', 'chot_luc' => now()->subMinute()->format('Y-m-d\TH:i:sP'),
        'thay_the_id' => $replacement, 'ly_do' => $replacement ? 'Fixture replacement' : null];
    $q = $controller->quote($request($input), (string) $contract->ho_so_du_hoc_id)->getData(true)['data'];
    $response = $controller->send($request([...$input, 'vnd_da_xem' => $q['vnd'], 'tai_khoan_da_xem' => $q['tai_khoan_nhan']]), (string) $contract->ho_so_du_hoc_id);
    checkPaymentTest($response->getStatusCode() === 201, 'Notice send failed.');

    return $response->getData(true)['data']['id'];
};
$seed = function (string $code, array $extra = []) use ($newContract, $attributes): array {
    $contract = $newContract();
    $id = DB::table('thong_bao_thanh_toan')->insertGetId($attributes($contract, ['ma_thanh_toan' => $code, ...$extra]));

    return [$contract, $id];
};
$payload = function (int $id, array $extra = []): array {
    static $provider = 700000;
    $n = DB::table('thong_bao_thanh_toan')->find($id);
    $provider++;

    return ['id' => $provider, 'gateway' => 'MBBank', 'accountNumber' => '000000000000', 'subAccount' => '',
        'code' => $n->ma_thanh_toan, 'content' => 'Thanh toan '.$n->ma_thanh_toan, 'transferType' => 'in',
        'transferAmount' => (string) $n->vnd, 'referenceCode' => 'CODE-TEST-'.$provider,
        'transactionDate' => now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'), ...$extra];
};
$deliver = function (array $p): void {
    $raw = json_encode($p, JSON_THROW_ON_ERROR);
    $stamp = (string) now()->timestamp;
    $r = Request::create('/api/webhooks/sepay', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json',
        'HTTP_X_SEPAY_TIMESTAMP' => $stamp,
        'HTTP_X_SEPAY_SIGNATURE' => 'sha256='.hash_hmac('sha256', $stamp.'.'.$raw, config('payments.webhook_secret'))], $raw);
    $response = (new SePayWebhookController)($r);
    checkPaymentTest($response->getStatusCode() === 200 && $response->getData(true)['success'], 'Signed webhook failed.');
};
$receiptCount = fn (HopDong $c): int => DB::table('thu_hop_dong')->where('hop_dong_id', $c->id)->count();

// Historical codes remain reserved even when no longer payable.
$seed('HPT00000001', ['trang_thai' => 'DA_THAY_THE']);
$seed('HPT00000002', ['trang_thai' => 'DA_THANH_TOAN']);
$scripted = new ScriptedPaymentCodes(['HPT00000001', 'HPT00000002', 'HPT00000003']);
app()->instance(MaThanhToanHp::class, $scripted);
$fresh = $newContract();
$freshId = $send($fresh);
app()->forgetInstance(MaThanhToanHp::class);
checkPaymentTest($scripted->calls === 3, 'Historical collision was not retried.');
checkPaymentTest(DB::table('thong_bao_thanh_toan')->find($freshId)->ma_thanh_toan === 'HPT00000003', 'Leading zeros were lost.');
$checkout = $controller->checkout($request([], 2), (string) $fresh->ho_so_du_hoc_id, (string) $freshId)->getData(true)['data'];
checkPaymentTest($checkout['qr_text'] === 'HP-SEPAY-SIMULATION:HPT00000003:26000001' && $checkout['qr_url'] === null, 'QR changed code or rounded amount.');
$results['historical_collision_retry_and_checkout'] = 'PASS';

// Exhaustion must roll back replacement state and must not create a notification.
$beforeCount = DB::table('thong_bao_thanh_toan')->count();
$beforeEvents = DB::table('lich_su_thanh_toan')->count();
$exhausted = new ScriptedPaymentCodes(['HPT00000001']);
app()->instance(MaThanhToanHp::class, $exhausted);
$status = null;
try {
    $send($fresh, $freshId);
} catch (HttpException $e) {
    $status = $e->getStatusCode();
} finally {
    app()->forgetInstance(MaThanhToanHp::class);
}
checkPaymentTest($status === 503 && $exhausted->calls === MaThanhToanHp::MAX_ATTEMPTS, 'Collision exhaustion is not bounded.');
checkPaymentTest(DB::table('thong_bao_thanh_toan')->count() === $beforeCount && DB::table('lich_su_thanh_toan')->count() === $beforeEvents, 'Failed issuance wrote records.');
checkPaymentTest(DB::table('thong_bao_thanh_toan')->find($freshId)->trang_thai === 'CHO_THANH_TOAN', 'Failed replacement invalidated old notice.');
$results['collision_exhaustion_rolls_back'] = 'PASS';

$unrelated = new ScriptedPaymentCodes(['HPT00000004']);
$caught = false;
try {
    $unrelated->createNotice($attributes($fresh)); // Same contract / stage / version, different code.
} catch (QueryException $e) {
    $caught = str_contains($e->getMessage(), 'uq_payment_notice_version');
}
checkPaymentTest($caught && $unrelated->calls === 1, 'Unrelated database errors must not be swallowed/retried.');
$results['only_code_unique_errors_retry'] = 'PASS';

$p = $payload($freshId);
$deliver($p);
$events = DB::table('lich_su_thanh_toan')->count();
$deliver($p);
checkPaymentTest($receiptCount($fresh) === 1 && DB::table('lich_su_thanh_toan')->count() === $events, 'New code duplicate webhook credited twice.');
$deliver([...$p, 'id' => 800001]);
checkPaymentTest($receiptCount($fresh) === 1 && DB::table('giao_dich_sepay')->where('provider_id', '800001')->value('ly_do') === 'DUPLICATE_BANK_REFERENCE', 'Bank reference duplicate not rejected.');
$results['new_code_duplicate_webhooks'] = 'PASS';

[$lateNew, $lateNewId] = $seed($generator->generate('simulation'), ['gui_luc' => now()->subDays(2)]);
$late = $payload($lateNewId, ['transactionDate' => now('Asia/Ho_Chi_Minh')->subDay()->format('Y-m-d H:i:s')]);
$deliver($late);
$deliver($late);
checkPaymentTest($receiptCount($lateNew) === 1, 'Late new-format payment was not accepted exactly once.');
$results['new_code_late_delivery'] = 'PASS';

foreach (['26000000', '26000002'] as $i => $amount) {
    $c = $newContract();
    $n = $send($c);
    $deliver($payload($n, ['transferAmount' => $amount]));
    checkPaymentTest($receiptCount($c) === 0 && DB::table('thong_bao_thanh_toan')->find($n)->trang_thai === 'CAN_KIEM_TRA', 'Wrong amount credited.');
}
$results['new_code_under_over_payment'] = 'PASS';

foreach (['HPT1234567', 'HPT123456789', 'HPT1234ABCD', 'HPL12345678', 'XHPT12345678', 'HPT12345678Z'] as $bad) {
    $p = $payload($freshId, ['code' => $bad, 'content' => $bad]);
    $deliver($p);
    checkPaymentTest(DB::table('giao_dich_sepay')->where('provider_id', $p['id'])->value('thong_bao_thanh_toan_id') === null, 'Invalid code partially matched a notice.');
}
$results['invalid_lengths_characters_prefix_boundaries'] = 'PASS';

// Legacy active notices still accept late valid bank timestamps; no code rewrites.
$oldCode = 'HPT00123456ABCDEF123456';
[$legacy, $legacyId] = $seed($oldCode, ['gui_luc' => now()->subDays(2)]);
$qr = $controller->checkout($request([], 2), (string) $legacy->ho_so_du_hoc_id, (string) $legacyId)->getData(true)['data'];
checkPaymentTest(str_contains($qr['qr_text'], $oldCode), 'Legacy QR code changed.');
$old = $payload($legacyId, ['code' => null, 'transactionDate' => now('Asia/Ho_Chi_Minh')->subDay()->format('Y-m-d H:i:s')]);
$deliver($old);
$deliver($old);
checkPaymentTest($receiptCount($legacy) === 1 && DB::table('thong_bao_thanh_toan')->find($legacyId)->ma_thanh_toan === $oldCode, 'Late legacy code was not preserved/deduplicated.');
$results['legacy_late_delivery_and_duplicate'] = 'PASS';

[$replaced, $oldId] = $seed('HPT12345678ABCDEF123456');
$replacement = $send($replaced, $oldId);
$deliver($payload($oldId));
checkPaymentTest($receiptCount($replaced) === 0 && DB::table('thong_bao_thanh_toan')->find($replacement)->trang_thai === 'CAN_KIEM_TRA', 'Old code after replacement did not freeze replacement.');
checkPaymentTest(DB::table('thong_bao_thanh_toan')->find($oldId)->ma_thanh_toan === 'HPT12345678ABCDEF123456', 'Replaced code was rewritten.');
$results['legacy_replaced_code_reconciliation'] = 'PASS';

// SePay's numeric template can extract a legacy code's first eight digits.
[$truncated, $truncatedId] = $seed('HPT11223344ABCDEF123456');
[$other, $otherId] = $seed('HPT11223344');
$p = $payload($truncatedId, ['code' => 'HPT11223344']);
$deliver($p);
$tx = DB::table('giao_dich_sepay')->where('provider_id', $p['id'])->first();
checkPaymentTest($tx->thong_bao_thanh_toan_id === $truncatedId && $tx->ly_do === 'AMBIGUOUS_OR_MISSING_CODE', 'Truncated legacy code linked to wrong notice.');
checkPaymentTest($receiptCount($truncated) === 0 && $receiptCount($other) === 0, 'Truncated legacy code credited.');
checkPaymentTest(DB::table('thong_bao_thanh_toan')->find($otherId)->trang_thai === 'CHO_THANH_TOAN', 'Unrelated new notice was frozen.');
$results['legacy_truncated_code_cannot_match_new_notice'] = 'PASS';

$p = $payload($otherId, ['content' => 'HPT11223344 HPT00123456ABCDEF123456']);
$deliver($p);
checkPaymentTest($receiptCount($other) === 0, 'Ambiguous new/legacy content credited.');
$results['mixed_codes_are_ambiguous'] = 'PASS';

// Two independent issuers deliberately draw the same code; UNIQUE arbitrates the race.
$children = [];
$contracts = [];
for ($i = 0; $i < 2; $i++) {
    $contracts[] = $c = $newContract();
    $data = $attributes($c, ['chot_luc' => now()->format('Y-m-d H:i:s'), 'gui_luc' => now()->format('Y-m-d H:i:s')]);
    $proc = proc_open([PHP_BINARY, __DIR__.'/payment-mariadb.php', 'issue-worker', base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), PAYMENT_TEST_DB],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), null, ['bypass_shell' => true, 'create_no_window' => true]);
    checkPaymentTest(is_resource($proc), 'Cannot start issuer worker.');
    fclose($pipes[0]);
    $children[] = [$proc, $pipes];
}
foreach ($children as [$proc, $pipes]) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    checkPaymentTest(proc_close($proc) === 0, 'Issuer failed: '.$err.$out);
}
$issued = DB::table('thong_bao_thanh_toan')->whereIn('hop_dong_id', array_map(fn ($c) => $c->id, $contracts))->pluck('ma_thanh_toan')->all();
checkPaymentTest(count($issued) === 2 && count(array_unique($issued)) === 2 && in_array('HPT87654321', $issued, true), 'Concurrent issuers did not retry the collision.');
$results['concurrent_code_collision'] = 'PASS';

return $results;
