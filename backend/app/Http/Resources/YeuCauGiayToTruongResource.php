<?php

namespace App\Http\Resources;

use App\Models\YeuCauGiayToTruong;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class YeuCauGiayToTruongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [...$this->resource->only([...YeuCauGiayToTruong::PUBLIC_FIELDS, 'created_at', 'updated_at']),
            'phien_ban_cap_nhat' => (int) ($this->lich_su_max_id ?? 0),
            'phien_ban_duoc_chon' => $this->phienBanDuocChon ? new PhienBanGiayToResource($this->phienBanDuocChon) : null,
            'tinh_trang_bo_sung' => $this->ngay_yeu_cau_bo_sung ? \App\Support\GiayToBoSung::status($this->resource) : null,
            'nguoi_xac_nhan_gui' => $this->gui_bo_sung_luc ? ($request->user()->role === 'STUDENT' ? 'HP' : \App\Support\NhatKyHoSo::actor($this->suKienGui?->nguoiThucHien?->loadMissing(['nhanVien', 'hocSinh']))) : null,
            ...($request->user()->role !== 'STUDENT' ? $this->resource->only(['ghi_chu_noi_bo', 'nguoi_tao_id', 'nguoi_cap_nhat_id', 'nguoi_nhan_ban_giay_id']) : [])];
    }
}
