<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DanhMucTin extends Model
{
    use HasFactory;

    protected $table = 'danh_muc_tin';

    /** @var list<string> */
    protected $fillable = [
        'ten_danh_muc',
        'duong_dan',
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

    /** @return HasMany<TinTuc, $this> */
    public function tinTuc(): HasMany
    {
        return $this->hasMany(TinTuc::class, 'danh_muc_tin_id', 'id');
    }
}
