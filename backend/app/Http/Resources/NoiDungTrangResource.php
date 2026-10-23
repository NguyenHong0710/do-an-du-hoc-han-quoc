<?php

namespace App\Http\Resources;

use App\Support\CauTrucGioiThieu;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NoiDungTrangResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->only(['id', 'ma_trang', 'tieu_de', 'tom_tat', 'noi_dung', 'trang_thai', 'updated_at']);
        if ($this->ma_trang === 'GIOI_THIEU') {
            $data['cau_truc'] = CauTrucGioiThieu::forResponse($this->cau_truc, $request->is('api/public/*'));
        }
        return $data;
    }
}
