<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ThongBao extends Model
{
    use HasFactory;

    protected $table = 'thong_bao';

    /** @var list<string> */
    protected $fillable = [
        'nguoi_nhan_id',
        'tieu_de',
        'noi_dung',
        'da_doc',
        'ho_so_du_hoc_id',
        'lich_su_giay_to_id',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'nguoi_nhan_id' => 'integer',
            'da_doc' => 'boolean',
            'ho_so_du_hoc_id' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiNhan(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_nhan_id', 'id');
    }

    /** @return BelongsTo<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): BelongsTo
    {
        return $this->belongsTo(HoSoDuHoc::class, 'ho_so_du_hoc_id', 'id');
    }

    public function suKienGiayTo(): BelongsTo
    {
        return $this->belongsTo(LichSuGiayTo::class, 'lich_su_giay_to_id');
    }
}
