<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class YeuCauGiayToTruong extends Model
{
    protected $table = 'yeu_cau_giay_to_truong';

    protected $guarded = ['id'];

    public const PUBLIC_FIELDS = ['id', 'dang_ky_truong_id', 'ma_yeu_cau', 'ten_yeu_cau', 'mo_ta', 'loai_giay_to_id',
        'nguon_tai_lieu', 'phien_ban_duoc_chon_id', 'trang_thai', 'noi_dung_yeu_cau_bo_sung', 'ly_do_khong_yeu_cau',
        'yeu_cau_ban_giay', 'trang_thai_ban_giay', 'ngay_nhan_ban_giay',
        'ngay_yeu_cau_bo_sung', 'han_bo_sung', 'gui_bo_sung_luc'];

    protected function casts(): array
    {
        return ['dang_ky_truong_id' => 'integer', 'loai_giay_to_id' => 'integer', 'phien_ban_duoc_chon_id' => 'integer',
            'yeu_cau_ban_giay' => 'boolean', 'ngay_nhan_ban_giay' => 'datetime', 'nguoi_nhan_ban_giay_id' => 'integer',
            'ngay_yeu_cau_bo_sung' => 'datetime', 'han_bo_sung' => 'datetime', 'gui_bo_sung_luc' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleting(fn () => throw new LogicException('Không xóa yêu cầu; dùng miễn có lý do và giữ lịch sử.'));
    }

    public function dangKyTruong(): BelongsTo
    {
        return $this->belongsTo(DangKyTruong::class, 'dang_ky_truong_id');
    }

    public function phienBanDuocChon(): BelongsTo
    {
        return $this->belongsTo(PhienBanGiayTo::class, 'phien_ban_duoc_chon_id');
    }

    public function phienBan(): HasMany
    {
        return $this->hasMany(PhienBanGiayTo::class, 'yeu_cau_giay_to_truong_id');
    }

    public function lichSu(): HasMany
    {
        return $this->hasMany(LichSuYeuCauGiayTo::class, 'yeu_cau_giay_to_truong_id');
    }

    public function suKienGui(): HasOne
    {
        return $this->hasOne(LichSuYeuCauGiayTo::class, 'yeu_cau_giay_to_truong_id')
            ->where('su_kien', 'SUA')->whereNotNull('sau->gui_bo_sung_luc')->whereNull('truoc->gui_bo_sung_luc');
    }
}
