<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class LanNopHoSoTruong extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lan_nop_ho_so_truong';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['dang_ky_truong_id' => 'integer', 'so_lan_nop' => 'integer', 'nguoi_xac_nhan_id' => 'integer', 'nop_luc' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa bằng chứng lần nộp.'));
        static::deleting(fn () => throw new LogicException('Không xóa bằng chứng lần nộp.'));
    }

    public function chiTiet(): HasMany
    {
        return $this->hasMany(ChiTietLanNopTruong::class, 'lan_nop_id');
    }
}
