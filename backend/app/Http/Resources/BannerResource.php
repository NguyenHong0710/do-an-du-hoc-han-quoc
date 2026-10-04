<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class BannerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'tieu_de', 'hinh_anh', 'lien_ket', 'vi_tri', 'thu_tu', 'trang_thai']),
            'hinh_anh_url' => Storage::disk('public')->url($this->hinh_anh),
            'hien_thi_tu' => $this->hien_thi_tu?->toISOString(),
            'hien_thi_den' => $this->hien_thi_den?->toISOString(),
        ];
    }
}
