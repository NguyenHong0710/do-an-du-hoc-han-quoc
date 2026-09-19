<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiaiDoanHoSo extends Model
{
    use HasFactory;

    protected $table = 'giai_doan_ho_so';

    /** @var list<string> */
    protected $fillable = [
        'ma_giai_doan',
        'ten_giai_doan',
        'giai_doan_cha_id',
        'thu_tu',
        'cach_xac_dinh',
        'mo_ta',
        'trang_thai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'giai_doan_cha_id' => 'integer',
            'thu_tu' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<GiaiDoanHoSo, $this> */
    public function giaiDoanCha(): BelongsTo
    {
        return $this->belongsTo(GiaiDoanHoSo::class, 'giai_doan_cha_id', 'id');
    }

    /** @return HasMany<GiaiDoanHoSo, $this> */
    public function giaiDoanCon(): HasMany
    {
        return $this->hasMany(GiaiDoanHoSo::class, 'giai_doan_cha_id', 'id');
    }

    /** @return HasMany<TienDoHoSo, $this> */
    public function tienDoHoSo(): HasMany
    {
        return $this->hasMany(TienDoHoSo::class, 'giai_doan_ho_so_id', 'id');
    }
}
