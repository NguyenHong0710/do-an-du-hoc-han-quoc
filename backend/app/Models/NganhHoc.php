<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NganhHoc extends Model
{
    use HasFactory;

    protected $table = 'nganh_hoc';

    /** @var list<string> */
    protected $fillable = [
        'ma_nganh',
        'ten_nganh',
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
        return $this->hasMany(HocSinh::class, 'nganh_mong_muon_id', 'id');
    }

    /** @return HasMany<ChuongTrinhTruong, $this> */
    public function chuongTrinhTruong(): HasMany
    {
        return $this->hasMany(ChuongTrinhTruong::class, 'nganh_hoc_id', 'id');
    }
}
