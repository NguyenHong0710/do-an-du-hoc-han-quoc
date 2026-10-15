<?php

namespace App\Support;

use App\Models\HoSoDuHoc;

class PhienBanThongTinHoSo
{
    public static function token(HoSoDuHoc $file, int $latestNoteId): string
    {
        // Existing append-only notes provide a revision even for A -> B -> A
        // edits within one DATETIME second. Callers writing hold the dossier lock.
        return hash_hmac('sha256', json_encode([
            $file->only(['id', 'nhan_vien_id', 'ghi_chu', 'trang_thai']), $latestNoteId,
        ], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
