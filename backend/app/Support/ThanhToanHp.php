<?php

namespace App\Support;

use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ThanhToanHp
{
    /** Read the existing confirmed receipt; never confirm or write a payment here. */
    public static function receptionCompletedAt(HoSoDuHoc $file): ?CarbonImmutable
    {
        if (! RequestSchema::hasTable('hop_dong') || ! RequestSchema::hasTable('thu_hop_dong')) return null;
        $contract = HopDong::where('ho_so_du_hoc_id', $file->id)->latest('id')->first();
        if (! $contract || $contract->trang_thai !== 'HOAN_TAT' || ! $contract->hoan_tat_luc) return null;
        $confirmed = DB::table('thu_hop_dong')->where('hop_dong_id', $contract->id)->where('dot', 1)
            ->whereNotNull('xac_nhan_luc')->value('xac_nhan_luc');
        if (! $confirmed) return null;
        $completed = CarbonImmutable::parse($confirmed, 'UTC')->max($contract->hoan_tat_luc);

        return $completed->isFuture() ? null : $completed;
    }

    public static function ready(): bool
    {
        return RequestSchema::hasTable('thong_bao_thanh_toan') && RequestSchema::hasTable('thu_hop_dong') && RequestSchema::hasTable('giao_dich_sepay')
            && RequestSchema::hasTable('lich_su_thanh_toan') && RequestSchema::hasColumn('thong_bao', 'lich_su_thanh_toan_id');
    }

    public static function enabled(): bool
    {
        $mode = config('payments.mode');
        if (! in_array($mode, ['simulation', 'sandbox', 'live'], true)) {
            return false;
        }
        if ($mode === 'live') {
            return config('payments.live_approved') === true && app()->environment('production');
        }

        return app()->environment(['local', 'testing']) && DB::connection()->getDatabaseName() !== 'du_hoc_han_quoc';
    }

    public static function requireEnabled(): void
    {
        abort_unless(self::ready() && self::enabled(), 503, 'Thanh toán chưa được mở trên môi trường này.');
        abort_unless(XacThucSePay::configured(), 503, 'Chưa cấu hình bảo mật thanh toán.');
        abort_unless(preg_match('/^[0-9]{6,30}$/D', (string) config('payments.account_number')) && trim((string) config('payments.account_name')) !== '', 503, 'Chưa cấu hình tài khoản nhận.');
    }

    public static function available(): bool
    {
        try {
            self::requireEnabled();

            return true;
        } catch (HttpException $e) {
            if ($e->getStatusCode() !== 503) {
                throw $e;
            }

            return false;
        }
    }

    public static function usd(string $total): string
    {
        try {
            $value = BigDecimal::of($total)->toScale(0, RoundingMode::UNNECESSARY);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['tong_usd' => 'Tổng hợp đồng phải là số USD nguyên.']);
        }
        if (! $value->isGreaterThan('2000')) {
            throw ValidationException::withMessages(['tong_usd' => 'Tổng hợp đồng phải trên 2.000 USD.']);
        }

        return (string) $value;
    }

    public static function money(string $usd, string $rate): string
    {
        try {
            $r = BigDecimal::of($rate);
            if (! $r->isPositive()) {
                throw new \RuntimeException;
            }
            $vnd = BigDecimal::of($usd)->multipliedBy($r)->toScale(0, RoundingMode::HALF_UP);
            // Provider QR limit; never split an installment automatically.
            if ($vnd->isLessThan('1000') || $vnd->isGreaterThan('499000000')) {
                throw new \RuntimeException;
            }

            return (string) $vnd;
        } catch (\Throwable) {
            throw ValidationException::withMessages(['ty_gia' => 'USD × tỷ giá được làm tròn đến 1 VNĐ (từ 0,5 làm lên) và phải trong khoảng 1.000–499.000.000 VNĐ; không tự chia nhỏ.']);
        }
    }

    public static function paid(int $contract): string
    {
        $total = BigDecimal::zero();
        foreach (DB::table('thu_hop_dong')->where('hop_dong_id', $contract)->pluck('usd') as $amount) {
            $total = $total->plus((string) $amount);
        }

        return (string) $total->toScale(0);
    }

    /** Caller locks the dossier first, as all existing timeline mutations do. */
    public static function eligibility(HoSoDuHoc $file, HopDong $contract, int $stage): array
    {
        QuyTrinhHopDong::ensure($file->trang_thai === 'DANG_XU_LY', 'Hồ sơ không còn đang xử lý.');
        QuyTrinhHopDong::ensure($contract->trang_thai === 'HOAN_TAT' && $contract->hoan_tat_luc !== null, 'Hợp đồng chưa được Admin xác nhận hoàn tất.');
        QuyTrinhHopDong::ensure((int) HopDong::where('ho_so_du_hoc_id', $file->id)->max('id') === $contract->id, 'Đã có lượt ký khác.');
        self::usd($contract->tong_usd);
        for ($i = 1; $i < $stage; $i++) {
            QuyTrinhHopDong::ensure(DB::table('thu_hop_dong')->where('hop_dong_id', $contract->id)->where('dot', $i)->exists(), 'Đợt trước chưa hoàn tất.');
        }
        $basis = ['hop_dong_id' => $contract->id, 'phien_ban' => $contract->phien_ban, 'hoan_tat_luc' => $contract->hoan_tat_luc->toISOString()];
        if ($stage > 1) {
            $code = $stage === 2 ? 'NHAN_INVOICE' : 'NHAN_VISA';
            // Reuse HP contracts and notices; release installment 3 on explicit visa PASS.
            if ($stage === 3 && QuyTrinhTruong::ready() && $file->dangKyTruong()->where('phien_ban_quy_trinh','>',0)->exists()) {
                $school = QuyTrinhTruong::official($file);
                $visa = $school?->quy_trinh['ket_qua_visa'] ?? [];
                QuyTrinhHopDong::ensure(($visa['trang_thai'] ?? null) === 'DAU' && !empty($visa['ngay']) && !\Carbon\CarbonImmutable::parse($visa['ngay'])->isFuture(), 'Chưa có kết quả visa đậu của trường chính thức.');
                $basis['ket_qua_visa'] = ['dang_ky_truong_id'=>$school->id,'phien_ban'=>$school->phien_ban_quy_trinh,'ngay'=>$visa['ngay']];
                return $basis;
            }
            $row = $file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', $code))->lockForUpdate()->first();
            QuyTrinhHopDong::ensure($row && $row->trang_thai === 'COMPLETED' && $row->ngay_hoan_thanh && ! $row->ngay_hoan_thanh->isFuture() && $row->nguoi_cap_nhat_id,
                $stage === 2 ? 'Chưa có căn cứ xác nhận đã nhận Invoice.' : 'Chưa có căn cứ xác nhận học viên đã có visa Hàn Quốc.');
            $basis['tien_do'] = $row->only(['id', 'phien_ban', 'trang_thai', 'ngay_hoan_thanh', 'nguoi_cap_nhat_id']);
        }

        return $basis;
    }

    public static function event(?int $fileId, ?int $notice, ?int $transaction, ?NguoiDung $actor, string $action,
        string $message, array $detail = [], bool $public = false, bool $notify = false): void
    {
        $event = DB::table('lich_su_thanh_toan')->insertGetId(['ho_so_du_hoc_id' => $fileId, 'thong_bao_thanh_toan_id' => $notice,
            'giao_dich_sepay_id' => $transaction, 'nguoi_thuc_hien_id' => $actor?->id, 'su_kien' => $action,
            'noi_dung' => $message, 'chi_tiet' => json_encode($detail, JSON_THROW_ON_ERROR), 'cong_khai' => $public, 'created_at' => now('UTC')]);
        if (! $notify) {
            return;
        }
        $file = $fileId ? HoSoDuHoc::find($fileId) : null;
        $recipients = NguoiDung::where('role', 'ADMIN')->pluck('id')->all();
        if ($public && $file) {
            $recipients[] = $file->hocSinh?->nguoi_dung_id;
            $recipients[] = $file->nhanVien?->nguoi_dung_id;
        }
        if ($action === 'DOT_SAN_SANG' && $file) $recipients[] = $file->nhanVien?->nguoi_dung_id;
        foreach (array_unique(array_filter($recipients)) as $id) {
            $user = NguoiDung::whereKey($id)->where('trang_thai', 'HOAT_DONG')->first();
            if (! $user || ($file && ! QuyenDangKyTruong::hoSo($user)->whereKey($fileId)->exists())) {
                continue;
            }
            DB::table('thong_bao')->insert(['nguoi_nhan_id' => $id, 'ho_so_du_hoc_id' => $fileId, 'lich_su_thanh_toan_id' => $event,
                'tieu_de' => 'Thanh toán hợp đồng', 'noi_dung' => $message, 'da_doc' => false, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }
        if ($action === 'THU_THANH_CONG' && $file) self::notifyEligible($file);
    }

    public static function notifyEligible(HoSoDuHoc $file): void
    {
        if (! self::ready() || ! self::available()) return;
        $contract = HopDong::where('ho_so_du_hoc_id', $file->id)->latest('id')->first();
        if (! $contract) return;
        $notices = DB::table('thong_bao_thanh_toan')->where('hop_dong_id', $contract->id)->orderByDesc('lan')->get();
        foreach (self::stages($file, $contract, $notices, true, true) as $stage) {
            if (! $stage['co_the_lap']) continue;
            if (DB::table('lich_su_thanh_toan')->where('ho_so_du_hoc_id', $file->id)->where('su_kien', 'DOT_SAN_SANG')
                ->where('chi_tiet->hop_dong_id', $contract->id)->where('chi_tiet->dot', $stage['dot'])->exists()) continue;
            self::event($file->id, null, null, null, 'DOT_SAN_SANG', 'Đợt '.$stage['dot'].' đã đủ điều kiện lập thông báo thanh toán.',
                ['hop_dong_id' => $contract->id, 'dot' => $stage['dot']], false, true);
        }
    }

    /** The API is the single source of truth for all three cards and admin actions. */
    public static function stages(HoSoDuHoc $file, ?HopDong $contract, $notices, bool $admin, bool $available): array
    {
        $rows = [];
        for ($stage = 1; $stage <= 3; $stage++) {
            $notice = $notices->firstWhere('dot', $stage);
            $paid = $contract && DB::table('thu_hop_dong')->where('hop_dong_id', $contract->id)->where('dot', $stage)->exists();
            $reason = $contract ? null : 'Chưa có hợp đồng.';
            if ($contract && ! $paid) {
                try {
                    self::eligibility($file, $contract, $stage);
                } catch (\Illuminate\Http\Exceptions\HttpResponseException $e) {
                    $reason = $e->getResponse()->getData()->message;
                } catch (ValidationException $e) {
                    $reason = implode(' ', $e->validator->errors()->all());
                }
            }
            $pending = $notice && (DoiSoatThanhToan::pendingFor($notice) || DoiSoatThanhToan::missing($notice->id));
            $state = $paid ? 'DA_THANH_TOAN' : ($pending ? 'CAN_KIEM_TRA' : ($reason ? 'CHUA_DU_DIEU_KIEN' : ($notice?->trang_thai ?? 'CHO_LAP_THONG_BAO')));
            $lock = $paid ? 'Đợt này đã thanh toán.' : ($reason ?? (! $available ? 'Thanh toán chưa được mở hoặc cấu hình chưa sẵn sàng.' : null));
            if (! $lock && $pending) $lock = 'Có giao dịch cần kiểm tra. Không chuyển thêm tiền.';
            if (! $lock && $notice && ($notice->moi_truong !== config('payments.mode') || $notice->tai_khoan_nhan !== config('payments.account_number') || $notice->ngan_hang_nhan !== config('payments.gateway'))) {
                $lock = 'Cấu hình tài khoản đã thay đổi. Liên hệ HP kiểm tra.';
            }
            if (! $lock && $notice && $notice->trang_thai !== 'CHO_THANH_TOAN') $lock = 'Thông báo không còn chờ thanh toán.';
            $editReason = $lock;
            if (! $editReason && $notice && DB::table('giao_dich_sepay')->where('thong_bao_thanh_toan_id', $notice->id)->exists()) {
                $editReason = 'Thông báo đã có giao dịch, kể cả đã hoàn; không được thay đổi snapshot.';
            }
            $rows[] = ['dot' => $stage, 'trang_thai' => $state, 'ly_do' => $lock ?? ($notice ? null : 'Đủ điều kiện, chờ Admin lập thông báo.'),
                'co_the_thanh_toan' => $notice && ! $lock, 'co_the_lap' => $admin && ! $notice && ! $editReason,
                'co_the_dieu_chinh' => $admin && $notice && ! $editReason, 'ly_do_khoa_dieu_chinh' => $editReason];
        }

        return $rows;
    }

    public static function issuedAt(string $value): CarbonImmutable
    {
        $at = CarbonImmutable::parse($value)->utc();
        QuyTrinhHopDong::ensure(! $at->isFuture(), 'Thời điểm chốt tỷ giá không được ở tương lai.');

        return $at;
    }
}
