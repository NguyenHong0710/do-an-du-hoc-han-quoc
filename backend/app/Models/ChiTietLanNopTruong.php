<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class ChiTietLanNopTruong extends Model
{
    public $timestamps = false;

    protected $table = 'chi_tiet_lan_nop_truong';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['snapshot' => 'array', 'lan_nop_id' => 'integer', 'dang_ky_truong_id' => 'integer', 'yeu_cau_giay_to_truong_id' => 'integer', 'phien_ban_giay_to_id' => 'integer'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Không sửa snapshot lần nộp.'));
        static::deleting(fn () => throw new LogicException('Không xóa snapshot lần nộp.'));
    }
}
