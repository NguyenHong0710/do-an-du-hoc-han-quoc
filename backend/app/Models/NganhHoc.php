<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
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

    /** @return BelongsToMany<ChuongTrinhTruong, $this> */
    public function chuongTrinhTruong(): BelongsToMany
    {
        return $this->belongsToMany(ChuongTrinhTruong::class, 'chuong_trinh_nganh', 'nganh_hoc_id', 'chuong_trinh_truong_id');
    }
}
