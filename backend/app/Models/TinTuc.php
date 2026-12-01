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
            'nguoi_tao_id' => 'integer',
            'xuat_ban_luc' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiTao(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_tao_id', 'id');
    }
}
