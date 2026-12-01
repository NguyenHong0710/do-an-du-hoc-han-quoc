<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GiayToHoSoResource extends JsonResource
{
    private ?\App\Support\DocumentHistoryBatch $history = null;

    public function withHistory(?\App\Support\DocumentHistoryBatch $history): static
    {
        $this->history = $history;
        return $this;
    }

    public function toArray(Request $request): array
    {
        return [...$this->resource->only(['id', 'ho_so_du_hoc_id', 'loai_giay_to_id', 'trang_thai', 'ngay_nop',
            'noi_dung_yeu_cau_bo_sung', 'ly_do_khong_yeu_cau', 'trang_thai_ban_giay', 'ngay_nhan_ban_giay', 'updated_at']),
            'loai_giay_to' => $this->loaiGiayTo->only(['id', 'ten_loai', 'ma_loai', 'mo_ta']),
            'phien_ban_cap_nhat' => (int) ($this->lich_su_max_id ?? 0),
            'yeu_cau_nop' => \App\Support\ChecklistGiayTo::selected($this->resource),
            'checklist_san_sang' => \App\Support\ChecklistGiayTo::ready(),
            'tiep_nhan' => \App\Support\QuyTrinhBuoc03::ready() ? \Illuminate\Support\Arr::except(\App\Support\TiepNhanGiayTo::view($this->resource, $this->history), $request->user()->role === 'STUDENT' ? ['ban_cu'] : []) : null,
            'phien_ban_hien_tai' => $this->phienBanHienTai ? new PhienBanGiayToResource($this->phienBanHienTai) : null,
            'can_ra_soat_file_cu' => false,
            ...($request->user()->role !== 'STUDENT' ? $this->resource->only(['ghi_chu', 'nguoi_cap_nhat_id', 'nguoi_nhan_ban_giay_id']) : [])];
    }
}
