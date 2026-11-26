<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LichSuDangKyTruong extends Model
{
    public const UPDATED_AT = null;
    // Preserve the legacy history API without writing a second audit record.
    public const LEGACY_VIEW_EVENTS = ['TAO','RUT','CAP_NHAT_KET_QUA','NOP_LAN_DAU','NOP_BO_SUNG','PHAN_HOI_TRUONG','GHI_NHAN_NOP_THU_CONG','NOP_HO_SO','TUYEN_SINH'];

    public function legacyEvent(): string
    {
        return match ($this->su_kien) {'NOP_HO_SO'=>'GHI_NHAN_NOP_THU_CONG','TUYEN_SINH'=>'CAP_NHAT_KET_QUA',default=>$this->su_kien};
    }

    protected $table = 'lich_su_dang_ky_truong';

    protected $fillable = ['dang_ky_truong_id', 'su_kien', 'trang_thai_truoc', 'trang_thai_sau', 'nguoi_thuc_hien_id', 'ly_do',
        'ngay_phong_van', 'ngay_ket_qua', 'noi_dung_ket_qua', 'lan_nop_id', 'phan_hoi', 'phan_hoi_luc', 'noi_dung_phan_hoi', 'yeu_cau_bo_sung_ids', 'ngay_nop_thuc_te'];

    protected function casts(): array
    {
        return ['dang_ky_truong_id' => 'integer', 'nguoi_thuc_hien_id' => 'integer',
            'ngay_phong_van' => 'datetime', 'ngay_ket_qua' => 'datetime', 'lan_nop_id' => 'integer', 'phan_hoi_luc' => 'datetime', 'yeu_cau_bo_sung_ids' => 'array', 'ngay_nop_thuc_te' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Không sửa lịch sử đăng ký.'));
        static::deleting(fn () => throw new \LogicException('Không xóa lịch sử đăng ký.'));
    }

    public function dangKyTruong(): BelongsTo
    {
        return $this->belongsTo(DangKyTruong::class, 'dang_ky_truong_id');
    }

    public function nguoiThucHien(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_thuc_hien_id');
    }
}
