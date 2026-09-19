<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GhiChuHoSo extends Model
{
    use HasFactory;

    protected $table = 'ghi_chu_ho_so';

    /** @var list<string> */
    protected $fillable = [
        'ho_so_du_hoc_id',
        'nguoi_tao_id',
        'noi_dung',
        'cho_hoc_sinh_xem',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'ho_so_du_hoc_id' => 'integer',
            'nguoi_tao_id' => 'integer',
            'cho_hoc_sinh_xem' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<HoSoDuHoc, $this> */
    public function hoSoDuHoc(): BelongsTo
    {
        return $this->belongsTo(HoSoDuHoc::class, 'ho_so_du_hoc_id', 'id');
    }

    /** @return BelongsTo<NguoiDung, $this> */
    public function nguoiTao(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_tao_id', 'id');
    }
}
