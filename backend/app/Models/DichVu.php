<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DichVu extends Model
{
    use HasFactory;

    protected $table = 'dich_vu';

    /** @var list<string> */
    protected $fillable = [
        'ten_dich_vu',
        'duong_dan',
        'tom_tat',
        'noi_dung',
        'hinh_anh',
        'thu_tu',
        'trang_thai',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'thu_tu' => 'integer',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }
}
