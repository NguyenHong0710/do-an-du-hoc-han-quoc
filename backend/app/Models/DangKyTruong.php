<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DangKyTruong extends Model
{
    protected $table = 'dang_ky_truong';

    protected $fillable = ['ho_so_du_hoc_id', 'chuong_trinh_truong_id', 'trang_thai', 'ngay_nop',
        'ngay_phong_van', 'ngay_ket_qua', 'ngay_rut', 'noi_dung_ket_qua', 'ly_do_rut', 'ghi_chu',
        'chot_giay_to_luc', 'nguoi_chot_giay_to_id', 'nguoi_tao_id', 'nguoi_cap_nhat_id'];

    protected function casts(): array
    {
        return ['quy_trinh'=>'array','phien_ban_quy_trinh'=>'integer','thu_tu_uu_tien'=>'integer','nguoi_xet_duyet_id'=>'integer','xet_duyet_luc'=>'datetime','ket_thuc_theo_duoi_luc'=>'datetime',
            'ho_so_du_hoc_id' => 'integer', 'chuong_trinh_truong_id' => 'integer',
            'nguoi_tao_id' => 'integer', 'nguoi_cap_nhat_id' => 'integer', 'nguoi_chot_giay_to_id' => 'integer',
            'ngay_nop' => 'datetime', 'ngay_phong_van' => 'datetime', 'ngay_ket_qua' => 'datetime',
            'ngay_rut' => 'datetime', 'chot_giay_to_luc' => 'datetime'];
    }

    public function hoSoDuHoc(): BelongsTo
    {
        return $this->belongsTo(HoSoDuHoc::class, 'ho_so_du_hoc_id');
    }

    public function chuongTrinhTruong(): BelongsTo
    {
        return $this->belongsTo(ChuongTrinhTruong::class, 'chuong_trinh_truong_id');
    }

    public function lichSu(): HasMany
    {
        return $this->hasMany(LichSuDangKyTruong::class, 'dang_ky_truong_id');
    }

    public function yeuCauGiayTo(): HasMany
    {
        return $this->hasMany(YeuCauGiayToTruong::class, 'dang_ky_truong_id');
    }

    public function lanNop(): HasMany
    {
        return $this->hasMany(LanNopHoSoTruong::class, 'dang_ky_truong_id');
    }

    public function nguoiTao(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_tao_id');
    }

    public function nguoiCapNhat(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_cap_nhat_id');
    }

    public function nguoiChotGiayTo(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_chot_giay_to_id');
    }
}
