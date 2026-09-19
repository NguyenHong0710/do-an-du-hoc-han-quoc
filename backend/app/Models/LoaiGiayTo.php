<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoaiGiayTo extends Model
{
    use HasFactory;

    protected $table = 'loai_giay_to';

    /** @var list<string> */
    protected $fillable = [
        'ma_loai',
        'ten_loai',
        'mo_ta',
        'thu_tu',
        'trang_thai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'thu_tu' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return HasMany<GiayToHoSo, $this> */
    public function giayToHoSo(): HasMany
    {
        return $this->hasMany(GiayToHoSo::class, 'loai_giay_to_id', 'id');
    }
}
