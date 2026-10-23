<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class PhienBanGiayTo extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'phien_ban_giay_to';

    protected $guarded = ['id'];

    protected $hidden = ['disk', 'duong_dan_file', 'sha256'];

    protected static function booted(): void
    {
        static::updating(function (self $version) {
            if ($version->isDirty(['giay_to_ho_so_id', 'yeu_cau_giay_to_truong_id', 'so_phien_ban', 'disk', 'duong_dan_file', 'ten_file_goc', 'mime_type',
                'kich_thuoc', 'sha256', 'nguoi_tai_len_id', 'created_at']) || $version->getOriginal('trang_thai_duyet') !== 'CHO_DUYET') {
                throw new LogicException('Không ghi đè file hoặc kết quả đã duyệt của phiên bản.');
            }
        });
        static::deleting(fn () => throw new LogicException('Không xóa phiên bản giấy tờ.'));
    }

    protected function casts(): array
    {
        return ['giay_to_ho_so_id' => 'integer', 'yeu_cau_giay_to_truong_id' => 'integer', 'so_phien_ban' => 'integer', 'kich_thuoc' => 'integer',
            'nguoi_tai_len_id' => 'integer', 'nguoi_duyet_id' => 'integer', 'duyet_luc' => 'datetime'];
    }

    public function giayToHoSo(): BelongsTo
    {
        return $this->belongsTo(GiayToHoSo::class, 'giay_to_ho_so_id');
    }

    public function nguoiTaiLen(): BelongsTo
    {
        return $this->belongsTo(NguoiDung::class, 'nguoi_tai_len_id');
    }
}
