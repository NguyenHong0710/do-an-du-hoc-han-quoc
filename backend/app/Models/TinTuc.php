<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TinTuc extends Model
{
    use HasFactory;

    protected $table = 'tin_tuc';

    /** @var list<string> */
    protected $fillable = [
        'danh_muc_tin_id',
        'nguoi_tao_id',
        'tieu_de',
        'duong_dan',
        'tom_tat',
        'noi_dung',
        'anh_dai_dien',
        'trang_thai',
        'xuat_ban_luc',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'danh_muc_tin_id' => 'integer',
            'nguoi_tao_id' => 'integer',
            'xuat_ban_luc' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<DanhMucTin, $this> */
    public function danhMucTin(): BelongsTo
    {
        return $this->belongsTo(DanhMucTin::class, 'danh_muc_tin_id', 'id');
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiTao(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_tao_id', 'id');
    }
}
