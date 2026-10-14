<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TienDoHoSo extends Model
{
    use HasFactory;

    protected $table = 'tien_do_ho_so';

    /** @var list<string> */
    protected $fillable = [
        'ho_so_du_hoc_id',
        'giai_doan_ho_so_id',
        'trang_thai',
        'ngay_bat_dau',
        'ngay_hoan_thanh',
        'ghi_chu',
        'ly_do_khong_ap_dung',
        'nguoi_cap_nhat_id',
        'noi_dung_cong_khai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ho_so_du_hoc_id' => 'integer',
            'giai_doan_ho_so_id' => 'integer',
            'ngay_bat_dau' => 'datetime',
            'ngay_hoan_thanh' => 'datetime',
            'nguoi_cap_nhat_id' => 'integer',
            'phien_ban' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): BelongsTo
    {
        return $this->belongsTo(HoSoDuHoc::class, 'ho_so_du_hoc_id', 'id');
    }

    /** @return BelongsTo<GiaiDoanHoSo, $this> */
    public function giaiDoanHoSo(): BelongsTo
    {
        return $this->belongsTo(GiaiDoanHoSo::class, 'giai_doan_ho_so_id', 'id');
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiCapNhat(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_cap_nhat_id', 'id');
    }

    public function lichSu(): HasMany
    {
        return $this->hasMany(LichSuTienDoHoSo::class, 'tien_do_ho_so_id');
    }
}
