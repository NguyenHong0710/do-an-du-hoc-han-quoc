<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ChuongTrinhTruongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'co_ho_so' => (bool) $this->ho_so_du_hoc_exists,
            'co_dang_ky' => (bool) $this->dang_ky_truong_exists,
            ...$this->resource->only(['id', 'ma_chuong_trinh', 'ten_chuong_trinh', 'truong_id', 'he_du_hoc_id',
                'nam_tuyen_sinh', 'thang_nhap_hoc', 'gpa_toi_thieu', 'thang_diem_gpa', 'topik_toi_thieu',
                'nam_tot_nghiep_tu', 'nam_tot_nghiep_den', 'khoang_trong_toi_da', 'hoc_phi_tu', 'hoc_phi_den', 'don_vi_tien',
                'chu_ky_hoc_phi', 'thong_tin_hoc_bong', 'dieu_kien_khac', 'da_xac_minh_day_du', 'can_danh_gia_thu_cong',
                'nguon_du_lieu', 'trang_thai', 'created_at', 'updated_at']),
            'ngay_mo_don' => $this->ngay_mo_don?->format('Y-m-d'),
            'han_nop_ho_so' => $this->han_nop_ho_so?->format('Y-m-d'),
            'ngay_xac_minh' => $this->ngay_xac_minh?->format('Y-m-d'),
            'truong' => $this->truong->only(['id', 'ma_truong', 'ten_truong']),
            'he_du_hoc' => $this->heDuHoc->only(['id', 'ma_he', 'ten_he']),
            'nganh_hoc_ids' => $this->nganhHoc->sortBy('id')->pluck('id')->values(),
            'nganh_hoc' => $this->nganhHoc->sortBy('id')->map(fn ($nganh) => $nganh->only(['id', 'ma_nganh', 'ten_nganh', 'trang_thai']))->values(),
        ];
    }
}
