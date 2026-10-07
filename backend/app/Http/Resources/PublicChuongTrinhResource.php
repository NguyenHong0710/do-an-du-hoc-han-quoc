<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicChuongTrinhResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only(['id', 'ten_chuong_trinh', 'nam_tuyen_sinh', 'thang_nhap_hoc',
                'gpa_toi_thieu', 'thang_diem_gpa', 'topik_toi_thieu', 'khoang_trong_toi_da',
                'hoc_phi_tu', 'hoc_phi_den', 'don_vi_tien', 'chu_ky_hoc_phi', 'thong_tin_hoc_bong', 'dieu_kien_khac']),
            'ngay_mo_don' => $this->ngay_mo_don?->format('Y-m-d'),
            'han_nop_ho_so' => $this->han_nop_ho_so?->format('Y-m-d'),
            'he_du_hoc' => $this->heDuHoc?->only(['id', 'ma_he', 'ten_he']),
            'nganh_hoc' => $this->nganhHoc->sortBy('id')->map(fn ($industry) => $industry->only(['id', 'ma_nganh', 'ten_nganh']))->values(),
        ];
    }
}
