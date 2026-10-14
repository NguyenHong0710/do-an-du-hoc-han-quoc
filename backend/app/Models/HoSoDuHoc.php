<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HoSoDuHoc extends Model
{
    use HasFactory;

    protected $table = 'ho_so_du_hoc';

    /** @var list<string> */
    protected $fillable = [
        'ma_ho_so',
        'hoc_sinh_id',
        'chuong_trinh_truong_id',
        'nhan_vien_id',
        'ngay_bat_dau',
        'trang_thai',
        'ghi_chu',
        'chot_giay_to_luc',
        'nguoi_chot_giay_to_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'hoc_sinh_id' => 'integer',
            'chuong_trinh_truong_id' => 'integer',
            'nhan_vien_id' => 'integer',
            'ngay_bat_dau' => 'date:Y-m-d',
            'chot_giay_to_luc' => 'datetime',
            'nguoi_chot_giay_to_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<HocSinh, $this> */
    public function hocSinh(): BelongsTo
    {
        return $this->belongsTo(HocSinh::class, 'hoc_sinh_id', 'id');
    }

    /** @return BelongsTo<ChuongTrinhTruong, $this> */
    public function chuongTrinhTruong(): BelongsTo
    {
        return $this->belongsTo(ChuongTrinhTruong::class, 'chuong_trinh_truong_id', 'id');
    }

    /** @return BelongsTo<NhanVien, $this> */
    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'nhan_vien_id', 'id');
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiChotGiayTo(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_chot_giay_to_id', 'id');
    }

    /** @return HasMany<GiayToHoSo, $this> */
    public function giayToHoSo(): HasMany
    {
        return $this->hasMany(GiayToHoSo::class, 'ho_so_du_hoc_id', 'id');
    }

    /** @return HasMany<TienDoHoSo, $this> */
    public function tienDoHoSo(): HasMany
    {
        return $this->hasMany(TienDoHoSo::class, 'ho_so_du_hoc_id', 'id');
    }

    /** @return HasMany<GhiChuHoSo, $this> */
    public function ghiChuHoSo(): HasMany
    {
        return $this->hasMany(GhiChuHoSo::class, 'ho_so_du_hoc_id', 'id');
    }

    /** @return HasMany<ThongBao, $this> */
    public function thongBao(): HasMany
    {
        return $this->hasMany(ThongBao::class, 'ho_so_du_hoc_id', 'id');
    }

    public function dangKyTruong(): HasMany
    {
        return $this->hasMany(DangKyTruong::class, 'ho_so_du_hoc_id');
    }

    public function lichSuChonTruong(): HasMany
    {
        return $this->hasMany(LichSuChonTruong::class, 'ho_so_du_hoc_id');
    }
}
