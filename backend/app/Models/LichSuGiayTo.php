<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class LichSuGiayTo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lich_su_giay_to';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['giay_to_ho_so_id' => 'integer', 'phien_ban_giay_to_id' => 'integer', 'nguoi_thuc_hien_id' => 'integer',
            'ngay_nhan_truoc' => 'datetime', 'ngay_nhan_sau' => 'datetime', 'chi_tiet_truoc' => 'array', 'chi_tiet_sau' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Lịch sử chỉ được thêm mới.'));
        static::deleting(fn () => throw new LogicException('Không xóa lịch sử giấy tờ.'));
    }
}
