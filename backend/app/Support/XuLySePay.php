<?php

namespace App\Support;

use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class XuLySePay
{
    public static function receive(array $data, string $raw): void
    {
        $mode = config('payments.mode');
        $pattern = MaThanhToanHp::pattern($mode);
        preg_match_all('/(?<![A-Z0-9])'.$pattern.'(?![A-Z0-9])/i', $data['content'], $matches);
        $codes = array_values(array_unique(array_map('strtoupper', $matches[0])));
        $code = strtoupper($data['code'] ?? '');
        // The full code in content wins for reconciliation when SePay's new template
        // truncates an old code. A disagreement still cannot credit any installment.
        $candidate = count($codes) === 1 ? $codes[0] : (preg_match('/^'.$pattern.'$/D', $code) ? $code : null);
        // HPK is reserved for a separate 5,000 VND acceptance check. It can never credit a student contract.
        preg_match_all('/(?<![A-Z0-9])HPK[0-9]{8}(?![A-Z0-9])/i', $data['content'], $probeMatches);
        $probeCodes = array_values(array_unique(array_map('strtoupper', $probeMatches[0])));
        $acceptance = count($probeCodes) > 0 || preg_match('/^HPK[0-9]{8}$/D', $code);
        $probeValidCode = count($probeCodes) === 1 && count($codes) === 0 && ($code === '' || $code === $probeCodes[0]);
        if ($acceptance) $candidate = count($probeCodes) === 1 ? $probeCodes[0] : ($code ?: null);
        $amount = (string) BigDecimal::of((string) $data['transferAmount'])->toScale(0);
        $provider = (string) $data['id'];
        $reference = trim($data['referenceCode'] ?? '');
        $at = CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $data['transactionDate'], 'Asia/Ho_Chi_Minh')->utc();
        $fingerprint = hash('sha256', json_encode([$provider, $data['gateway'], $data['accountNumber'], $data['subAccount'] ?? '',
            $code, $data['content'], $data['transferType'], $amount, $data['transactionDate'], $reference, $data['status_present']], JSON_THROW_ON_ERROR));
        $bankKey = $reference === '' ? null : hash('sha256', json_encode([$mode, $data['gateway'], $data['accountNumber'], $reference], JSON_THROW_ON_ERROR));

        DB::transaction(function () use ($data, $raw, $mode, $codes, $code, $candidate, $amount, $provider, $reference, $at, $fingerprint, $bankKey, $acceptance, $probeValidCode) {
            $snapshot = $candidate && ! $acceptance ? DB::table('thong_bao_thanh_toan')->where('ma_thanh_toan', $candidate)->first() : null;
            $file = null;
            $contract = null;
            $notice = null;
            if ($snapshot) {
                $contract = HopDong::findOrFail($snapshot->hop_dong_id);
                // Dossier -> contract -> notice -> transaction, shared with notice creation.
                $file = HoSoDuHoc::whereKey($contract->ho_so_du_hoc_id)->lockForUpdate()->firstOrFail();
                $contract = HopDong::whereKey($contract->id)->lockForUpdate()->firstOrFail();
                $notice = DB::table('thong_bao_thanh_toan')->where('id', $snapshot->id)->lockForUpdate()->first();
            }
            $old = DB::table('giao_dich_sepay')->where('moi_truong', $mode)->where('provider_id', $provider)->lockForUpdate()->first();
            if ($old) {
                if (! hash_equals($old->fingerprint, $fingerprint)) {
                    DB::table('giao_dich_sepay')->where('id', $old->id)->update(['trang_thai' => 'CAN_DOI_SOAT', 'ly_do' => 'PROVIDER_ID_CONFLICT']);
                    // Do not alter an already recorded receipt or move it to a different dossier.
                    ThanhToanHp::event(null, $old->thong_bao_thanh_toan_id, $old->id, null, 'WEBHOOK_CONFLICT',
                        'Webhook cùng ID nhưng nội dung khác, cần đối soát.', ['incoming_fingerprint' => $fingerprint], false, true);
                }

                return;
            }
            $bankDuplicate = $bankKey ? DB::table('giao_dich_sepay')->where('bank_key', $bankKey)->lockForUpdate()->first() : null;
            if ($bankDuplicate && SePayRecovery::sameBankTransfer($bankDuplicate, $data, $at->format('Y-m-d H:i:s'), $amount)) {
                return; // API UUID and numeric webhook ID identify the same bank transfer.
            }
            $missing = $notice ? DoiSoatThanhToan::missing($notice->id) : null;
            $recovering = $missing && json_decode($missing->chi_tiet, true)['bank_reference'] === $reference;
            $reason = match (true) {
                $bankDuplicate !== null => 'DUPLICATE_BANK_REFERENCE',
                $data['gateway'] !== config('payments.gateway') => 'WRONG_BANK',
                $data['accountNumber'] !== config('payments.account_number') => 'WRONG_ACCOUNT',
                ! empty($data['subAccount']) => 'UNSUPPORTED_SUBACCOUNT',
                $data['transferType'] !== 'in' => 'NOT_INCOMING',
                $data['status_present'] => 'UNSUPPORTED_STATUS_FIELD',
                $reference === '' => 'MISSING_BANK_REFERENCE',
                $acceptance => $probeValidCode ? 'ACCEPTANCE_ONLY' : 'ACCEPTANCE_CODE_CONFLICT',
                ! $notice => 'UNKNOWN_PAYMENT_CODE',
                count($codes) !== 1 || ($code !== '' && $code !== $codes[0]) => 'AMBIGUOUS_OR_MISSING_CODE',
                $notice->moi_truong !== $mode => 'WRONG_ENVIRONMENT',
                $notice->tai_khoan_nhan !== $data['accountNumber'] => 'RECEIVER_CHANGED',
                $notice->trang_thai !== 'CHO_THANH_TOAN' && ! ($notice->trang_thai === 'CAN_KIEM_TRA' && $recovering) => 'NOTICE_NOT_PAYABLE',
                ! BigDecimal::of($amount)->isEqualTo((string) $notice->vnd) => 'AMOUNT_MISMATCH',
                $at->greaterThan(now('UTC')->addMinutes(5)) => 'FUTURE_TRANSACTION',
                $at->lessThan(CarbonImmutable::parse($notice->gui_luc, 'UTC')) => 'TRANSACTION_BEFORE_NOTICE',
                DoiSoatThanhToan::pendingFor($notice) => 'UNRESOLVED_TRANSACTIONS',
                default => null,
            };
            if ($reason === null) {
                try {
                    ThanhToanHp::eligibility($file, $contract, (int) $notice->dot);
                } catch (HttpResponseException|ValidationException) {
                    $reason = 'MILESTONE_NO_LONGER_VALID';
                }
                if (DB::table('thu_hop_dong')->where('hop_dong_id', $contract->id)->where('dot', $notice->dot)->exists()) {
                    $reason = 'INSTALLMENT_ALREADY_PAID';
                }
            }
            $id = DB::table('giao_dich_sepay')->insertGetId(['moi_truong' => $mode, 'provider_id' => $provider, 'bank_reference' => $reference ?: null,
                'bank_key' => $bankDuplicate ? null : $bankKey, 'fingerprint' => $fingerprint, 'thong_bao_thanh_toan_id' => $notice?->id,
                'gateway' => $data['gateway'], 'tai_khoan' => $data['accountNumber'], 'ma_thanh_toan' => $candidate ?? ($code ?: null),
                'chieu' => $data['transferType'], 'vnd' => $amount, 'giao_dich_luc' => $at, 'nhan_luc' => now('UTC'),
                'trang_thai' => $reason ? 'CAN_DOI_SOAT' : 'DANG_XU_LY', 'ly_do' => $reason, 'payload_ma_hoa' => Crypt::encryptString($raw)]);
            if ($reason) {
                // An old QR can still receive money. Freeze its replacement too; never invite a second payment.
                $active = $notice ? DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $notice->hop_dong_id)
                    ->where('dot', $notice->dot)->latest('lan')->lockForUpdate()->first() : null;
                if ($active && $active->trang_thai === 'CHO_THANH_TOAN') {
                    DB::table('thong_bao_thanh_toan')->where('id', $active->id)->update(['trang_thai' => 'CAN_KIEM_TRA']);
                    ThanhToanHp::event($file->id, $active->id, $id, null, 'CAN_KIEM_TRA', 'Có giao dịch cần HP kiểm tra. Vui lòng không chuyển thêm tiền.', [], true, true);
                }
                ThanhToanHp::event($file?->id, $notice?->id, $id, null, 'CAN_DOI_SOAT', 'Giao dịch SePay '.$provider.' cần đối soát: '.$reason,
                    ['reason' => $reason], false, true);

                return;
            }
            DB::table('thu_hop_dong')->insert(['hop_dong_id' => $contract->id, 'dot' => $notice->dot, 'thong_bao_thanh_toan_id' => $notice->id,
                'giao_dich_sepay_id' => $id, 'usd' => $notice->usd, 'vnd' => $amount, 'thu_luc' => $at, 'xac_nhan_luc' => now('UTC')]);
            DB::table('giao_dich_sepay')->where('id', $id)->update(['trang_thai' => 'DA_GHI_NHAN']);
            DB::table('thong_bao_thanh_toan')->where('id', $notice->id)->update(['trang_thai' => 'DA_THANH_TOAN']);
            ThanhToanHp::event($file->id, $notice->id, $id, null, 'THU_THANH_CONG',
                ($mode === 'live' ? '' : '[Thử nghiệm] ').'Đã ghi nhận thanh toán đợt '.$notice->dot.': '.$amount.' VNĐ ('.$notice->usd.' USD).',
                ['provider_id' => $provider, 'bank_reference' => $reference], true, true);
        }, 3);
    }
}
