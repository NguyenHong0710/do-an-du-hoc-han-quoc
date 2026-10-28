<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LichSuYeuCauGiayTo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lich_su_yeu_cau_giay_to';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['truoc' => 'array', 'sau' => 'array'];
    }

    public function nguoiThucHien(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_thuc_hien_id');
    }

    public function yeuCauGiayTo(): BelongsTo
    {
        return $this->belongsTo(YeuCauGiayToTruong::class, 'yeu_cau_giay_to_truong_id');
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Lịch sử checklist chỉ được thêm mới.'));
        static::deleting(fn () => throw new LogicException('Không xóa lịch sử checklist.'));
    }
}
