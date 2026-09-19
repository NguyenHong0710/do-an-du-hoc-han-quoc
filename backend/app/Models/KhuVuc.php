<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class KhuVuc extends Model
{
    use HasFactory;

    protected $table = 'khu_vuc';

    /** @var list<string> */
    protected $fillable = [
        'ma_khu_vuc',
        'ten_khu_vuc',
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
        return $this->hasMany(HocSinh::class, 'khu_vuc_mong_muon_id', 'id');
    }

    /** @return HasMany<Truong, $this> */
    public function truong(): HasMany
    {
        return $this->hasMany(Truong::class, 'khu_vuc_id', 'id');
    }
}
