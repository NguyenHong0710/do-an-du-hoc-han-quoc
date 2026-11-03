<?php

namespace App\Support;

use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Append-only resolution evidence; original bank payloads and receipts are immutable. */
class DoiSoatThanhToan
{
    public static function unresolved(): Builder
    {
        return DB::table('giao_dich_sepay')->where('trang_thai', 'CAN_DOI_SOAT')
            ->where(fn ($q) => $q->where('ly_do', 'PROVIDER_ID_CONFLICT')->orWhereNotExists(fn ($resolved) => $resolved->selectRaw('1')->from('lich_su_thanh_toan as resolved')
                ->whereColumn('resolved.giao_dich_sepay_id', 'giao_dich_sepay.id')->where('resolved.su_kien', 'DOI_SOAT_HOAN_TOAN_BO')));
    }

    public static function pendingFor(object $notice): bool
    {
        // A transfer to a replaced notice also freezes the current version of that installment.
        return self::unresolved()->whereIn('thong_bao_thanh_toan_id', DB::table('thong_bao_thanh_toan')
            ->where('hop_dong_id', $notice->hop_dong_id)->where('dot', $notice->dot)->select('id'))->exists();
    }

    public static function missing(int $notice): ?object
    {
        $last = DB::table('lich_su_thanh_toan')->where('thong_bao_thanh_toan_id', $notice)
            ->whereIn('su_kien', ['CHO_WEBHOOK_GUI_LAI', 'DONG_CHO_WEBHOOK', 'THU_THANH_CONG'])->latest('id')->first();

        return $last?->su_kien === 'CHO_WEBHOOK_GUI_LAI' ? $last : null;
    }

    public static function revision(int $notice): int
    {
        return (int) DB::table('lich_su_thanh_toan')->where('thong_bao_thanh_toan_id', $notice)->max('id');
    }

    private static function receiptFree(object $notice, ?object $tx = null): void
    {
        QuyTrinhHopDong::ensure(! DB::table('thu_hop_dong')->where('hop_dong_id', $notice->hop_dong_id)->where('dot', $notice->dot)->exists(), 'Đợt này đã thu; cần xử lý riêng, không sửa khoản thu.');
        if ($tx) {
            QuyTrinhHopDong::ensure(! DB::table('thu_hop_dong')->where('giao_dich_sepay_id', $tx->id)->exists(), 'Giao dịch đã gắn khoản thu; không được thay đổi.');
        }
    }

    private static function bankSafe(object $tx, object $notice): void
    {
        QuyTrinhHopDong::ensure($tx->moi_truong === config('payments.mode') && $notice->moi_truong === $tx->moi_truong
            && $tx->gateway === config('payments.gateway') && $notice->ngan_hang_nhan === $tx->gateway
            && $tx->tai_khoan === config('payments.account_number') && $notice->tai_khoan_nhan === $tx->tai_khoan
            && $tx->chieu === 'in' && BigDecimal::of((string) $tx->vnd)->isPositive()
            && $tx->bank_reference && $tx->bank_key, 'Ngân hàng, tài khoản, chiều tiền hoặc mã giao dịch không hợp lệ.');
        QuyTrinhHopDong::ensure(! in_array($tx->ly_do, ['PROVIDER_ID_CONFLICT', 'DUPLICATE_BANK_REFERENCE', 'UNSUPPORTED_STATUS_FIELD', 'UNSUPPORTED_SUBACCOUNT'], true), 'Giao dịch xung đột hoặc không hỗ trợ; không thể giải quyết tại đây.');
        $payload = json_decode(Crypt::decryptString($tx->payload_ma_hoa), true, 64, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        QuyTrinhHopDong::ensure(empty($payload['subAccount']) && ! array_key_exists('status', $payload) && ! array_key_exists('transactionStatus', $payload), 'Payload ngân hàng không đủ điều kiện.');
        QuyTrinhHopDong::ensure(! DB::table('giao_dich_sepay')->where('moi_truong', $tx->moi_truong)->where('gateway', $tx->gateway)
            ->where('tai_khoan', $tx->tai_khoan)->where('bank_reference', $tx->bank_reference)->where('id', '!=', $tx->id)->exists(), 'Mã giao dịch ngân hàng bị trùng; cần xác minh riêng.');
    }

    public static function resolve(NguoiDung $actor, int $fileId, int $transaction, array $data): void
    {
        DB::transaction(function () use ($actor, $fileId, $transaction, $data) {
            if ($data['thao_tac'] === 'HOAN_TOAN_BO') {
                // Single stable mutex row for cross-dossier refund reference reuse.
                NguoiDung::where('role', 'ADMIN')->orderBy('id')->lockForUpdate()->firstOrFail();
            }
            $file = QuyenDangKyTruong::hoSo($actor)->whereKey($fileId)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($actor, $file);
            $snapshot = DB::table('thong_bao_thanh_toan')->find($data['thong_bao_id']);
            abort_unless($snapshot, 404);
            $contract = HopDong::whereKey($snapshot->hop_dong_id)->where('ho_so_du_hoc_id', $fileId)->lockForUpdate()->firstOrFail();
            $notice = DB::table('thong_bao_thanh_toan')->where('id', $snapshot->id)->lockForUpdate()->first();
            $tx = DB::table('giao_dich_sepay')->where('id', $transaction)->lockForUpdate()->first();
            abort_unless($tx && (! $tx->thong_bao_thanh_toan_id || $tx->thong_bao_thanh_toan_id === $notice->id), 404);
            $revision = (int) DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id', $tx->id)->max('id');
            QuyTrinhHopDong::ensure($revision === (int) $data['phien_ban'], 'Đối soát đã thay đổi. Hãy tải lại.');
            QuyTrinhHopDong::ensure(self::unresolved()->where('id', $tx->id)->exists(), 'Giao dịch đã được giải quyết.');
            QuyTrinhHopDong::ensure(! DB::table('thu_hop_dong')->where('giao_dich_sepay_id', $tx->id)->exists(), 'Giao dịch đã gắn khoản thu; không được thay đổi.');
            self::bankSafe($tx, $notice);
            $detail = ['ly_do_goc' => $tx->ly_do, 'bang_chung' => $data['bang_chung'], 'ghi_chu' => $data['noi_dung'],
                'bank_reference' => $tx->bank_reference, 'vnd' => (string) $tx->vnd, 'ma_goc' => $tx->ma_thanh_toan];
            $action = $data['thao_tac'];
            if ($action === 'LIEN_KET') {
                QuyTrinhHopDong::ensure(! $tx->thong_bao_thanh_toan_id && $tx->ly_do === 'UNKNOWN_PAYMENT_CODE', 'Chỉ liên kết giao dịch chưa xác định mã; không chuyển giao dịch sang hồ sơ khác.');
                DB::table('giao_dich_sepay')->where('id', $tx->id)->update(['thong_bao_thanh_toan_id' => $notice->id]);
                self::freeze($notice);
                ThanhToanHp::event($fileId, $notice->id, $tx->id, $actor, 'DOI_SOAT_LIEN_KET', 'Admin liên kết giao dịch sai mã với thông báo.', $detail);
                ThanhToanHp::event($fileId, $notice->id, $tx->id, $actor, 'CAN_KIEM_TRA', 'HP đang đối soát giao dịch. Vui lòng không chuyển thêm tiền.', [], true, true);

                return;
            }
            QuyTrinhHopDong::ensure($tx->thong_bao_thanh_toan_id === $notice->id, 'Cần liên kết và kiểm tra giao dịch trước khi giải quyết.');
            if ($action === 'XAC_NHAN_DUNG_TIEN') {
                self::receiptFree($notice, $tx);
                QuyTrinhHopDong::ensure(in_array($tx->ly_do, ['UNKNOWN_PAYMENT_CODE', 'AMBIGUOUS_OR_MISSING_CODE', 'NOTICE_NOT_PAYABLE', 'MILESTONE_NO_LONGER_VALID'], true), 'Không được bỏ qua nguyên nhân đối soát này.');
                QuyTrinhHopDong::ensure(in_array($notice->trang_thai, ['CHO_THANH_TOAN', 'CAN_KIEM_TRA'], true)
                    && (int) DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $contract->id)->where('dot', $notice->dot)->max('lan') === (int) $notice->lan, 'Thông báo cũ hoặc không còn hiệu lực.');
                QuyTrinhHopDong::ensure(BigDecimal::of((string) $tx->vnd)->isEqualTo((string) $notice->vnd), 'Số tiền phải khớp hoàn toàn; không ghi nhận thiếu hoặc dư.');
                $at = CarbonImmutable::parse($tx->giao_dich_luc, 'UTC');
                QuyTrinhHopDong::ensure($at->greaterThanOrEqualTo(CarbonImmutable::parse($notice->gui_luc, 'UTC')) && $at->lessThanOrEqualTo(now('UTC')->addMinutes(5)), 'Thời điểm giao dịch không hợp lệ.');
                QuyTrinhHopDong::ensure(! self::unresolved()->where('id', '!=', $tx->id)->whereIn('thong_bao_thanh_toan_id', DB::table('thong_bao_thanh_toan')
                    ->where('hop_dong_id', $contract->id)->where('dot', $notice->dot)->select('id'))->exists(), 'Còn giao dịch khác chưa đối soát trong đợt này.');
                QuyTrinhHopDong::ensure(! self::missing($notice->id), 'Còn yêu cầu tìm webhook chưa đóng.');
                ThanhToanHp::eligibility($file, $contract, (int) $notice->dot);
                DB::table('thu_hop_dong')->insert(['hop_dong_id' => $contract->id, 'dot' => $notice->dot, 'thong_bao_thanh_toan_id' => $notice->id,
                    'giao_dich_sepay_id' => $tx->id, 'usd' => $notice->usd, 'vnd' => $notice->vnd, 'thu_luc' => $tx->giao_dich_luc,
                    'xac_nhan_luc' => now('UTC'), 'phuong_thuc' => 'SEPAY_DOI_SOAT']);
                DB::table('giao_dich_sepay')->where('id', $tx->id)->update(['trang_thai' => 'DA_GHI_NHAN']);
                DB::table('thong_bao_thanh_toan')->where('id', $notice->id)->update(['trang_thai' => 'DA_THANH_TOAN']);
                ThanhToanHp::event($fileId, $notice->id, $tx->id, $actor, 'DOI_SOAT_XAC_NHAN', 'Xác nhận giao dịch đúng tiền sau đối chiếu.', $detail);
                ThanhToanHp::event($fileId, $notice->id, $tx->id, $actor, 'THU_THANH_CONG', 'Đã đối soát thanh toán đợt '.$notice->dot.': '.$notice->vnd.' VNĐ ('.$notice->usd.' USD).', [], true, true);

                return;
            }
            QuyTrinhHopDong::ensure($action === 'HOAN_TOAN_BO' && (string) $data['vnd_hoan'] === (string) $tx->vnd, 'Phải xác nhận đã hoàn toàn bộ đúng số VNĐ của giao dịch.');
            $refundReference = trim($data['ma_hoan_tien']);
            QuyTrinhHopDong::ensure($refundReference !== $tx->bank_reference, 'Mã hoàn tiền phải khác mã nhận tiền.');
            QuyTrinhHopDong::ensure(! DB::table('lich_su_thanh_toan')->where('su_kien', 'DOI_SOAT_HOAN_TOAN_BO')
                ->where('chi_tiet->ma_hoan_tien', $refundReference)->exists(), 'Mã chứng từ hoàn tiền đã sử dụng.');
            ThanhToanHp::event($fileId, $notice->id, $tx->id, $actor, 'DOI_SOAT_HOAN_TOAN_BO', 'Admin xác nhận chứng từ đã hoàn toàn bộ tiền ngoài hệ thống.',
                [...$detail, 'ma_hoan_tien' => $refundReference, 'vnd_hoan' => (string) $tx->vnd]);
            self::unfreeze($notice);
            ThanhToanHp::event($fileId, $notice->id, $tx->id, $actor, 'DA_DOI_SOAT_HOAN', 'HP đã xác nhận hoàn toàn bộ giao dịch cần đối soát. Khoản này không được tính vào thanh toán hợp đồng.', [], true, true);
        }, 3); // Retry deadlocks; the full transaction rolls back before retrying.
    }

    private static function freeze(object $notice): void
    {
        DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $notice->hop_dong_id)->where('dot', $notice->dot)
            ->where('trang_thai', 'CHO_THANH_TOAN')->update(['trang_thai' => 'CAN_KIEM_TRA']);
    }

    private static function unfreeze(object $notice): void
    {
        if (self::pendingFor($notice)) {
            return;
        }
        $latest = DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $notice->hop_dong_id)->where('dot', $notice->dot)->latest('lan')->first();
        if ($latest && ! self::missing($latest->id)) {
            DB::table('thong_bao_thanh_toan')->where('id', $latest->id)->where('trang_thai', 'CAN_KIEM_TRA')->update(['trang_thai' => 'CHO_THANH_TOAN']);
        }
    }

    public static function trackMissing(NguoiDung $actor, int $fileId, int $noticeId, array $data): void
    {
        DB::transaction(function () use ($actor, $fileId, $noticeId, $data) {
            $file = HoSoDuHoc::whereKey($fileId)->lockForUpdate()->firstOrFail();
            QuyenDangKyTruong::kiemTraGhi($actor, $file);
            $snapshot = DB::table('thong_bao_thanh_toan')->find($noticeId);
            abort_unless($snapshot, 404);
            $contract = HopDong::whereKey($snapshot->hop_dong_id)->where('ho_so_du_hoc_id', $fileId)->lockForUpdate()->firstOrFail();
            $notice = DB::table('thong_bao_thanh_toan')->where('id', $noticeId)->lockForUpdate()->first();
            QuyTrinhHopDong::ensure(self::revision($noticeId) === (int) $data['phien_ban'], 'Thông báo đã thay đổi. Hãy tải lại.');
            self::receiptFree($notice);
            QuyTrinhHopDong::ensure($notice->moi_truong === config('payments.mode') && in_array($notice->trang_thai, ['CHO_THANH_TOAN', 'CAN_KIEM_TRA'], true), 'Thông báo không còn hiệu lực.');
            $pending = self::missing($noticeId);
            $open = $data['thao_tac'] === 'CHO_GUI_LAI';
            QuyTrinhHopDong::ensure($open ? ! $pending : (bool) $pending, 'Trạng thái yêu cầu webhook đã thay đổi.');
            if ($open) {
                ThanhToanHp::eligibility($file, $contract, (int) $notice->dot);
                QuyTrinhHopDong::ensure(! self::pendingFor($notice), 'Có giao dịch cần xử lý trong danh sách đối soát.');
                QuyTrinhHopDong::ensure(! DB::table('giao_dich_sepay')->where('moi_truong', $notice->moi_truong)
                    ->where('gateway', $notice->ngan_hang_nhan)->where('tai_khoan', $notice->tai_khoan_nhan)->where('bank_reference', $data['bank_reference'])->exists(), 'Giao dịch đã có trong hệ thống; hãy đối soát giao dịch đó.');
                self::freeze($notice);
            }
            ThanhToanHp::event($fileId, $noticeId, null, $actor, $open ? 'CHO_WEBHOOK_GUI_LAI' : 'DONG_CHO_WEBHOOK',
                $open ? 'Theo dõi webhook thất lạc; Admin cần yêu cầu gửi lại tại SePay.' : 'Admin đóng yêu cầu tìm webhook sau đối chiếu.',
                ['bank_reference' => $open ? $data['bank_reference'] : json_decode($pending->chi_tiet, true)['bank_reference'],
                    'bang_chung' => $data['bang_chung'], 'ghi_chu' => $data['noi_dung']]);
            if (! $open) {
                self::unfreeze($notice);
            }
            ThanhToanHp::event($fileId, $noticeId, null, $actor, 'THONG_BAO_DOI_SOAT',
                $open ? 'HP đang kiểm tra giao dịch chưa nhận được thông báo ngân hàng. Không chuyển thêm tiền.' : 'HP đã kết thúc kiểm tra webhook. Hãy kiểm tra trạng thái thanh toán trước khi thao tác.', [], true, true);
        });
    }
}
