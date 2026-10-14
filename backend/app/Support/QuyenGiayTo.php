<?php

namespace App\Support;

use App\Models\HocSinh;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Illuminate\Database\Eloquent\Model;

class QuyenGiayTo
{
    public static function lockFile(NguoiDung $user, string $id): HoSoDuHoc
    {
        $snapshot = QuyenDangKyTruong::hoSo($user)->findOrFail($id);
        $student = HocSinh::whereKey($snapshot->hoc_sinh_id)->lockForUpdate()->firstOrFail();
        $file = HoSoDuHoc::whereKey($id)->lockForUpdate()->firstOrFail();
        if ($user->role === 'STUDENT') {
            $account = NguoiDung::whereKey($user->id)->sharedLock()->firstOrFail();
            abort_unless($student->nguoi_dung_id === $user->id, 404);
            abort_unless($account->role === 'STUDENT' && $account->trang_thai === 'HOAT_DONG', 403);
            if ($file->trang_thai !== 'DANG_XU_LY') {
                QuyenDangKyTruong::loi('Chỉ được tải giấy tờ khi hồ sơ đang xử lý.');
            }
        } else {
            QuyenDangKyTruong::kiemTraGhi($user, $file);
        }

        return $file;
    }

    public static function revision(Model $doc, int $expected): void
    {
        $latest = $doc->lichSu()->orderByDesc('id')->lockForUpdate()->first();
        if ($expected !== ($latest?->id ?? 0)) {
            QuyenDangKyTruong::loi('Giấy tờ đã thay đổi. Hãy tải lại trước khi thao tác.');
        }
    }
}
