<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Banner extends Model
{
    use HasFactory;

    public const VI_TRI_TRANG_CHU = 'TRANG_CHU';

    protected $table = 'banner';

    /** @var list<string> */
    protected $fillable = [
        'tieu_de',
        'hinh_anh',
        'lien_ket',
        'vi_tri',
        'thu_tu',
        'hien_thi_tu',
        'hien_thi_den',
        'trang_thai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'thu_tu' => 'integer',
            'hien_thi_tu' => 'datetime',
            'hien_thi_den' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
