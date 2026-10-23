<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Model;

class NoiDungTrang extends Model
{
    use HasFactory;

    protected $table = 'noi_dung_trang';

    protected $fillable = ['ma_trang', 'tieu_de', 'tom_tat', 'noi_dung', 'trang_thai', 'nguoi_cap_nhat_id', 'cau_truc'];

    protected function casts(): array
    {
        return ['cau_truc' => 'array', 'nguoi_cap_nhat_id' => 'integer', 'created_at' => 'datetime', 'updated_at' => 'datetime'];
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiCapNhat(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_cap_nhat_id');
    }
}
