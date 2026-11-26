<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class DichVuResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only(['id', 'ten_dich_vu', 'duong_dan', 'tom_tat', 'noi_dung', 'hinh_anh', 'thu_tu', 'trang_thai', 'created_at', 'updated_at']),
            'anh_noi_dung' => \App\Support\AnhNoiDungDichVu::urls((string)$this->noi_dung),
            'hinh_anh_url' => $this->hinh_anh ? Storage::disk('public')->url($this->hinh_anh) : null];
    }
}
