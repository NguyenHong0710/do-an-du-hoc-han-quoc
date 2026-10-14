<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LichSuChonTruong extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'lich_su_chon_truong';

    protected $fillable = ['ho_so_du_hoc_id', 'dang_ky_truong_id', 'chuong_trinh_truoc_id',
        'chuong_trinh_sau_id', 'su_kien', 'nguoi_thuc_hien_id', 'ly_do'];

    protected function casts(): array
    {
        return ['ho_so_du_hoc_id' => 'integer', 'dang_ky_truong_id' => 'integer', 'chuong_trinh_truoc_id' => 'integer',
            'chuong_trinh_sau_id' => 'integer', 'nguoi_thuc_hien_id' => 'integer'];
    }

    public function hoSoDuHoc(): BelongsTo
    {
        return $this->belongsTo(HoSoDuHoc::class, 'ho_so_du_hoc_id');
    }

    public function dangKyTruong(): BelongsTo
    {
        return $this->belongsTo(DangKyTruong::class, 'dang_ky_truong_id');
    }

    public function chuongTrinhTruoc(): BelongsTo
    {
        return $this->belongsTo(ChuongTrinhTruong::class, 'chuong_trinh_truoc_id');
    }

    public function chuongTrinhSau(): BelongsTo
    {
        return $this->belongsTo(ChuongTrinhTruong::class, 'chuong_trinh_sau_id');
    }

    public function nguoiThucHien(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_thuc_hien_id');
    }
}
