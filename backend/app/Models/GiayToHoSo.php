<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class GiayToHoSo extends Model
{
    use HasFactory;

    protected $table = 'giay_to_ho_so';

    /** @var list<string> */
    protected $fillable = [
        'ho_so_du_hoc_id',
        'loai_giay_to_id',
        'trang_thai',
        'ghi_chu',
        'ngay_nop',
        'noi_dung_yeu_cau_bo_sung',
        'ly_do_khong_yeu_cau',
        'nguoi_cap_nhat_id',
        'duong_dan_file',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ho_so_du_hoc_id' => 'integer',
            'loai_giay_to_id' => 'integer',
            'ngay_nop' => 'datetime',
            'nguoi_cap_nhat_id' => 'integer',
            'phien_ban_hien_tai_id' => 'integer',
            'cau_hinh_ban_giay_luc' => 'datetime',
            'can_dich_thuat' => 'boolean',
            'can_cong_chung' => 'boolean',
            'thuoc_bo_tem' => 'boolean',
            'yeu_cau_nop' => 'boolean',
            'so_ban_can_nop' => 'integer',
            'so_ban_da_nhan' => 'integer',
            'ban_giay_hop_le' => 'boolean',
            'yeu_cau_nop_luc' => 'datetime',
            'ngay_nhan_ban_giay' => 'datetime',
            'nguoi_nhan_ban_giay_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): BelongsTo
    {
        return $this->belongsTo(HoSoDuHoc::class, 'ho_so_du_hoc_id', 'id');
    }

    /** @return BelongsTo<LoaiGiayTo, $this> */
    public function loaiGiayTo(): BelongsTo
    {
        return $this->belongsTo(LoaiGiayTo::class, 'loai_giay_to_id', 'id');
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiCapNhat(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_cap_nhat_id', 'id');
    }

    public function phienBan(): HasMany
    {
        return $this->hasMany(PhienBanGiayTo::class, 'giay_to_ho_so_id');
    }

    public function phienBanHienTai(): BelongsTo
    {
        return $this->belongsTo(PhienBanGiayTo::class, 'phien_ban_hien_tai_id');
    }

    public function lichSu(): HasMany
    {
        return $this->hasMany(LichSuGiayTo::class, 'giay_to_ho_so_id');
    }

    public function banGiay(): HasMany
    {
        return $this->hasMany(BanGiayHoSo::class, 'giay_to_ho_so_id');
    }
}
