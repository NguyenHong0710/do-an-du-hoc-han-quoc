<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DanhMucTinResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource->only(['id', 'ten_danh_muc', 'duong_dan', 'mo_ta', 'trang_thai', 'created_at', 'updated_at']);
    }
}
