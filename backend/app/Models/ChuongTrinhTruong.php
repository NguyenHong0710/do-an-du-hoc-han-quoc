<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChuongTrinhTruong extends Model
{
    use HasFactory;

    protected $table = 'chuong_trinh_truong';

    /** @var list<string> */
    protected $fillable = [
        'ma_chuong_trinh',
        'ten_chuong_trinh',
        'truong_id',
        'he_du_hoc_id',
        'nam_tuyen_sinh',
        'thang_nhap_hoc',
        'gpa_toi_thieu',
        'thang_diem_gpa',
        'topik_toi_thieu',
        'nam_tot_nghiep_tu',
        'nam_tot_nghiep_den',
        'khoang_trong_toi_da',
        'hoc_phi_tu',
        'hoc_phi_den',
        'don_vi_tien',
        'chu_ky_hoc_phi',
        'thong_tin_hoc_bong',
        'ngay_mo_don',
        'han_nop_ho_so',
        'dieu_kien_khac',
        'da_xac_minh_day_du',
        'can_danh_gia_thu_cong',
        'nguon_du_lieu',
        'ngay_xac_minh',
        'trang_thai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'truong_id' => 'integer',
            'he_du_hoc_id' => 'integer',
            'nam_tuyen_sinh' => 'integer',
            'thang_nhap_hoc' => 'integer',
            'gpa_toi_thieu' => 'decimal:2',
            'thang_diem_gpa' => 'decimal:2',
            'topik_toi_thieu' => 'integer',
            'nam_tot_nghiep_tu' => 'integer',
            'nam_tot_nghiep_den' => 'integer',
            'khoang_trong_toi_da' => 'integer',
            'hoc_phi_tu' => 'decimal:2',
            'hoc_phi_den' => 'decimal:2',
            'ngay_mo_don' => 'date:Y-m-d',
            'han_nop_ho_so' => 'date:Y-m-d',
            'da_xac_minh_day_du' => 'boolean',
            'can_danh_gia_thu_cong' => 'boolean',
            'ngay_xac_minh' => 'date:Y-m-d',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Truong, $this> */
    public function truong(): BelongsTo
    {
        return $this->belongsTo(Truong::class, 'truong_id', 'id');
    }

    /** @return BelongsTo<HeDuHoc, $this> */
    public function heDuHoc(): BelongsTo
    {
        return $this->belongsTo(HeDuHoc::class, 'he_du_hoc_id', 'id');
    }

    /** @return BelongsToMany<NganhHoc, $this> */
    public function nganhHoc(): BelongsToMany
    {
        return $this->belongsToMany(NganhHoc::class, 'chuong_trinh_nganh', 'chuong_trinh_truong_id', 'nganh_hoc_id');
    }

    /** @return HasMany<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): HasMany
    {
        return $this->hasMany(HoSoDuHoc::class, 'chuong_trinh_truong_id', 'id');
    }

    public function dangKyTruong(): HasMany
    {
        return $this->hasMany(DangKyTruong::class, 'chuong_trinh_truong_id');
    }
}
