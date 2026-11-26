<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class PublicTruongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'phan_loai_top' => $this->resource->phan_loai_top,
            ...$this->resource->only(['id', 'ma_truong', 'ten_truong', 'ten_tieng_han', 'ten_tieng_anh', 'hinh_anh', 'dia_chi', 'website']),
            'hinh_anh_url' => $this->hinh_anh ? Storage::disk('public')->url($this->hinh_anh) : null,
            'khu_vuc' => $this->khuVuc?->only(['id', 'ma_khu_vuc', 'ten_khu_vuc']),
            'gioi_thieu' => $this->when($this->resource->relationLoaded('chuongTrinhTruong'), $this->gioi_thieu),
            'thong_tin_ky_tuc_xa' => $this->when($this->resource->relationLoaded('chuongTrinhTruong'), $this->thong_tin_ky_tuc_xa),
            'chuong_trinh' => PublicChuongTrinhResource::collection($this->whenLoaded('chuongTrinhTruong')),
        ];
    }
}
