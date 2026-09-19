<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class YeuCauTuVan extends Model
{
    use HasFactory;

    protected $table = 'yeu_cau_tu_van';

    /** @var list<string> */
    protected $fillable = [
        'nguoi_dung_id',
        'nhan_vien_id',
        'ho_ten_lien_he',
        'email_lien_he',
        'so_dien_thoai_lien_he',
        'noi_dung',
        'trang_thai',
        'ket_qua_xu_ly',
        'hoan_thanh_luc',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'nguoi_dung_id' => 'integer',
            'nhan_vien_id' => 'integer',
            'hoan_thanh_luc' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiDung(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_dung_id', 'id');
    }

    /** @return BelongsTo<NhanVien, $this> */
    public function nhanVien(): BelongsTo
    {
        return $this->belongsTo(NhanVien::class, 'nhan_vien_id', 'id');
    }
}
