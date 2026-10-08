<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HocSinh extends Model
{
    use HasFactory;

    protected $table = 'hoc_sinh';

    /** @var list<string> */
    protected $fillable = [
        'nguoi_dung_id',
        'ho_ten',
        'so_dien_thoai',
        'ngay_sinh',
        'gioi_tinh',
        'dia_chi',
        'cccd',
        'nguoi_lien_he',
        'so_dien_thoai_nguoi_lien_he',
        'truong_da_tot_nghiep',
        'nam_tot_nghiep',
        'diem_trung_binh',
        'thang_diem_gpa',
        'trinh_do_tieng_han',
        'trinh_do_topik',
        'khoang_trong_hoc_tap',
        'thoi_diem_khai_bao',
        'he_du_hoc_mong_muon_id',
        'nganh_mong_muon_id',
        'khu_vuc_mong_muon_id',
        'ghi_chu_nguyen_vong',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cho_phep_chinh_sua' => 'boolean',
            'hoan_tat_luc' => 'datetime',
            'phien_ban_ho_so' => 'integer',
            'nguoi_dung_id' => 'integer',
            'ngay_sinh' => 'date:Y-m-d',
            'nam_tot_nghiep' => 'integer',
            'diem_trung_binh' => 'decimal:2',
            'thang_diem_gpa' => 'decimal:2',
            'trinh_do_topik' => 'integer',
            'khoang_trong_hoc_tap' => 'integer',
            'thoi_diem_khai_bao' => 'date:Y-m-d',
            'he_du_hoc_mong_muon_id' => 'integer',
            'nganh_mong_muon_id' => 'integer',
            'khu_vuc_mong_muon_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiDung(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_dung_id', 'id');
    }

    /** @return BelongsTo<HeDuHoc, $this> */
    public function heDuHocMongMuon(): BelongsTo
    {
        return $this->belongsTo(HeDuHoc::class, 'he_du_hoc_mong_muon_id', 'id');
    }

    /** @return BelongsTo<NganhHoc, $this> */
    public function nganhMongMuon(): BelongsTo
    {
        return $this->belongsTo(NganhHoc::class, 'nganh_mong_muon_id', 'id');
    }

    /** @return BelongsTo<KhuVuc, $this> */
    public function khuVucMongMuon(): BelongsTo
    {
        return $this->belongsTo(KhuVuc::class, 'khu_vuc_mong_muon_id', 'id');
    }

    /** @return HasMany<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): HasMany
    {
        return $this->hasMany(HoSoDuHoc::class, 'hoc_sinh_id', 'id');
    }
}
