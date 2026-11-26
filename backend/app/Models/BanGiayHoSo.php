<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BanGiayHoSo extends Model
{
    protected $table = 'ban_giay_ho_so';
    protected $guarded = ['id'];
    protected static function booted(): void
    {
        static::saving(fn (self $copy) => \App\Support\LoaiBanGiay::validate($copy->loai_ban));
    }

    protected function casts(): array
    {
        return ['giay_to_ho_so_id' => 'integer', 'so_can_nop' => 'integer', 'so_da_nhan' => 'integer', 'ap_dung' => 'boolean'];
    }
}
