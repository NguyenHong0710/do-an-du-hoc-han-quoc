<?php

namespace App\Support;

use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Exceptions\HttpResponseException;

class QuyenDangKyTruong
{
    public static function hoSo(NguoiDung $user): Builder
    {
        $query = HoSoDuHoc::query();

        return match ($user->role) {
            'ADMIN' => $query,
            'STAFF' => $query->where('trang_thai', 'DANG_XU_LY')
                ->whereHas('nhanVien', fn ($q) => $q->where('nguoi_dung_id', $user->id)->where('trang_thai', 'DANG_LAM')),
            'STUDENT' => $query->whereHas('hocSinh', fn ($q) => $q->where('nguoi_dung_id', $user->id)),
            default => $query->whereRaw('1 = 0'),
        };
    }

    public static function kiemTraGhi(NguoiDung $user, HoSoDuHoc $file): void
    {
        if (! in_array($user->role, ['ADMIN', 'STAFF'], true)) {
            self::loi('Bạn không có quyền thay đổi đăng ký.', 403);
        }
        if ($user->role === 'STAFF') {
            // The caller holds the file lock: reassignment cannot race this write.
            $staff = $file->nhanVien()->sharedLock()->first();
            if (! $staff || $staff->nguoi_dung_id !== $user->id || $staff->trang_thai !== 'DANG_LAM') {
                self::loi('Không tìm thấy dữ liệu yêu cầu.', 404);
            }
        }
        $account = NguoiDung::whereKey($user->id)->sharedLock()->first();
        if (! $account || $account->role !== $user->role || $account->trang_thai !== 'HOAT_DONG') {
            self::loi('Tài khoản không còn quyền thao tác.', 403);
        }
        if ($file->trang_thai !== 'DANG_XU_LY') {
            self::loi('Chỉ được thay đổi đăng ký khi hồ sơ đang xử lý.', 409);
        }
    }

    public static function loi(string $message, int $status = 409): never
    {
        throw new HttpResponseException(response()->json(['success' => false, 'message' => $message, 'errors' => null], $status));
    }
}
