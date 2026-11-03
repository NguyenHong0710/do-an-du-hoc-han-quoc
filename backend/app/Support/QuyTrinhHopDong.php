<?php

namespace App\Support;

use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class QuyTrinhHopDong
{
    public static function ready(): bool
    {
        return Schema::hasTable('hop_dong') && Schema::hasTable('tep_hop_dong')
            && Schema::hasTable('lich_su_hop_dong') && Schema::hasColumn('thong_bao', 'lich_su_hop_dong_id');
    }

    public static function dossier(NguoiDung $user, string $id): HoSoDuHoc
    {
        $file = QuyenDangKyTruong::hoSo($user)->whereKey($id)->lockForUpdate()->firstOrFail();
        if ($user->role === 'STUDENT') {
            $account = NguoiDung::whereKey($user->id)->sharedLock()->firstOrFail();
            abort_unless($account->role === 'STUDENT' && $account->trang_thai === 'HOAT_DONG', 403);
            QuyenDangKyTruong::hoSo($account)->whereKey($id)->firstOrFail();
            self::ensure($file->trang_thai === 'DANG_XU_LY', 'Hồ sơ hiện chỉ được xem.');
        } else {
            QuyenDangKyTruong::kiemTraGhi($user, $file);
        }

        return $file;
    }

    public static function current(HoSoDuHoc $file, string $id, int $version): HopDong
    {
        $contract = HopDong::where('ho_so_du_hoc_id', $file->id)->whereKey($id)->lockForUpdate()->firstOrFail();
        self::ensure((int) HopDong::where('ho_so_du_hoc_id', $file->id)->max('id') === $contract->id,
            'Đã có lượt ký mới. Vui lòng tải lại.');
        self::ensure($contract->phien_ban === $version, 'Dữ liệu đã thay đổi. Vui lòng tải lại trước khi thao tác.');

        return $contract;
    }

    public static function ensure(bool $condition, string $message): void
    {
        if (! $condition) {
            QuyenDangKyTruong::loi($message);
        }
    }

    public static function event(HoSoDuHoc $file, HopDong $contract, NguoiDung $actor, string $action,
        string $message, array $before, array $after, ?string $recipients = null): int
    {
        $id = DB::table('lich_su_hop_dong')->insertGetId(['hop_dong_id' => $contract->id,
            'nguoi_thuc_hien_id' => $actor->id, 'su_kien' => $action, 'noi_dung' => $message,
            'truoc' => json_encode($before, JSON_THROW_ON_ERROR), 'sau' => json_encode($after, JSON_THROW_ON_ERROR), 'created_at' => now('UTC')]);
        $ids = match ($recipients) {
            'STUDENT' => [$file->hocSinh?->nguoi_dung_id],
            'HP' => [$file->nhanVien?->nguoi_dung_id, ...NguoiDung::where('role', 'ADMIN')->pluck('id')->all()],
            default => [],
        };
        foreach (array_unique(array_filter($ids)) as $recipientId) {
            $recipient = NguoiDung::whereKey($recipientId)->where('trang_thai', 'HOAT_DONG')->first();
            if (! $recipient || ! QuyenDangKyTruong::hoSo($recipient)->whereKey($file->id)->exists()) {
                continue;
            }
            DB::table('thong_bao')->insert(['nguoi_nhan_id' => $recipientId, 'ho_so_du_hoc_id' => $file->id,
                'lich_su_hop_dong_id' => $id, 'tieu_de' => 'Hợp đồng & Thanh toán', 'noi_dung' => $message,
                'da_doc' => false, 'created_at' => now('UTC'), 'updated_at' => now('UTC')]);
        }

        return $id;
    }
}
