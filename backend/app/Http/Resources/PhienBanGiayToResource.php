<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PhienBanGiayToResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only(['id', 'so_phien_ban', 'ten_file_goc', 'mime_type', 'kich_thuoc', 'created_at',
            'trang_thai_duyet', 'duyet_luc', 'ly_do_tu_choi']),
            ...($request->user()->role !== 'STUDENT' ? $this->resource->only(['nguoi_tai_len_id', 'nguoi_duyet_id']) : [])];
    }
}
