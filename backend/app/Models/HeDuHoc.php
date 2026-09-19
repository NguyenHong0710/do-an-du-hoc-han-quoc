<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HeDuHoc extends Model
{
    use HasFactory;

    protected $table = 'he_du_hoc';

    /** @var list<string> */
    protected $fillable = [
        'ma_he',
        'ten_he',
        'mo_ta',
        'trang_thai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return HasMany<HocSinh, $this> */
    public function hocSinhCoNguyenVong(): HasMany
    {
        return $this->hasMany(HocSinh::class, 'he_du_hoc_mong_muon_id', 'id');
    }

    /** @return HasMany<ChuongTrinhTruong, $this> */
    public function chuongTrinhTruong(): HasMany
    {
        return $this->hasMany(ChuongTrinhTruong::class, 'he_du_hoc_id', 'id');
    }
}
