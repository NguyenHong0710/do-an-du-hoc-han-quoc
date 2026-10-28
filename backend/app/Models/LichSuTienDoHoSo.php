<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class LichSuTienDoHoSo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lich_su_tien_do_ho_so';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['chi_tiet_truoc'=>'array','chi_tiet_sau'=>'array','tien_do_ho_so_id' => 'integer', 'ho_so_du_hoc_id' => 'integer', 'phien_ban' => 'integer',
            'nguoi_cap_nhat_id' => 'integer', 'ngay_bat_dau_truoc' => 'datetime', 'ngay_bat_dau_sau' => 'datetime',
            'ngay_hoan_thanh_truoc' => 'datetime', 'ngay_hoan_thanh_sau' => 'datetime', 'created_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Lịch sử tiến độ chỉ được thêm mới.'));
        static::deleting(fn () => throw new LogicException('Không xóa lịch sử tiến độ.'));
    }

    public function nguoiCapNhat(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_cap_nhat_id');
    }
}
