<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class TinTucResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $fields = $this->resource->only(['id', 'danh_muc_tin_id', 'tieu_de', 'duong_dan', 'tom_tat', 'noi_dung', 'anh_dai_dien', 'trang_thai', 'created_at', 'updated_at']);
        if ($request->user()?->role === 'ADMIN') $fields['nguoi_tao_id'] = $this->nguoi_tao_id;

        return [...$fields,
            'anh_noi_dung_urls' => \App\Support\NoiDungTinTuc::urls((string)$this->noi_dung),
            'xuat_ban_luc' => $this->xuat_ban_luc?->toISOString(),
            'anh_dai_dien_url' => $this->anh_dai_dien ? Storage::disk('public')->url($this->anh_dai_dien) : null,
            'danh_muc_tin' => $this->whenLoaded('danhMucTin', fn () => $this->danhMucTin?->only(['id', 'ten_danh_muc', 'duong_dan', 'trang_thai'])),
        ];
    }
}
