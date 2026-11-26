<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Truong extends Model
{
    use HasFactory;

    protected $table = 'truong';

    /** @var list<string> */
    protected $fillable = [
        'ma_truong',
        'phan_loai_top',
        'ten_truong',
        'ten_tieng_han',
        'ten_tieng_anh',
        'hinh_anh',
        'gioi_thieu',
        'dia_chi',
        'khu_vuc_id',
        'website',
        'trang_thai',
        'thong_tin_ky_tuc_xa',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'khu_vuc_id' => 'integer',
            'phan_loai_top' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<KhuVuc, $this> */
    public function khuVuc(): BelongsTo
    {
        return $this->belongsTo(KhuVuc::class, 'khu_vuc_id', 'id');
    }

    /** @return HasMany<ChuongTrinhTruong, $this> */
    public function chuongTrinhTruong(): HasMany
    {
        return $this->hasMany(ChuongTrinhTruong::class, 'truong_id', 'id');
    }
}
