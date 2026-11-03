<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class HopDong extends Model
{
    protected $table = 'hop_dong';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['tong_usd' => 'decimal:2', 'phien_ban' => 'integer', 'luot_ky' => 'integer', 'hoan_tat_luc' => 'datetime'];
    }
}
