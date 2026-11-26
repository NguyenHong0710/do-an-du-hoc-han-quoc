<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class TruongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'phan_loai_top' => $this->resource->phan_loai_top,
            ...$this->resource->only(['id', 'ma_truong', 'ten_truong', 'ten_tieng_han', 'ten_tieng_anh', 'hinh_anh', 'gioi_thieu',
                'dia_chi', 'khu_vuc_id', 'website', 'trang_thai', 'thong_tin_ky_tuc_xa', 'created_at', 'updated_at']),
            'khu_vuc' => $this->khuVuc?->only(['id', 'ma_khu_vuc', 'ten_khu_vuc']),
            'hinh_anh_url' => $this->hinh_anh ? Storage::disk('public')->url($this->hinh_anh) : null,
        ];
    }
}
