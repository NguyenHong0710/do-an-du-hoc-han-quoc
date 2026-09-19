<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NhanVien extends Model
{
    use HasFactory;

    protected $table = 'nhan_vien';

    /** @var list<string> */
    protected $fillable = [
        'nguoi_dung_id',
        'ho_ten',
        'so_dien_thoai',
        'ma_nhan_vien',
        'ngay_vao_lam',
        'trang_thai',
        'ghi_chu',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'nguoi_dung_id' => 'integer',
            'ngay_vao_lam' => 'date:Y-m-d',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiDung(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_dung_id', 'id');
    }

    /** @return HasMany<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): HasMany
    {
        return $this->hasMany(HoSoDuHoc::class, 'nhan_vien_id', 'id');
    }

    /** @return HasMany<YeuCauTuVan, $this> */
    public function yeuCauTuVan(): HasMany
    {
        return $this->hasMany(YeuCauTuVan::class, 'nhan_vien_id', 'id');
    }
}
