<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HocSinhResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->resource->only([
                'id', 'nguoi_dung_id', 'ho_ten', 'so_dien_thoai', 'gioi_tinh', 'dia_chi', 'cccd',
                'nguoi_lien_he', 'so_dien_thoai_nguoi_lien_he', 'truong_da_tot_nghiep', 'nam_tot_nghiep',
                'diem_trung_binh', 'thang_diem_gpa', 'trinh_do_tieng_han', 'trinh_do_topik',
                'khoang_trong_hoc_tap', 'he_du_hoc_mong_muon_id', 'nganh_mong_muon_id',
                'khu_vuc_mong_muon_id', 'ghi_chu_nguyen_vong', 'created_at', 'updated_at',
            ]),
            'ngay_sinh' => $this->ngay_sinh?->format('Y-m-d'),
            'cho_phep_chinh_sua' => $this->cho_phep_chinh_sua,
            'hoan_tat_luc' => $this->hoan_tat_luc?->toIso8601String(),
            'phien_ban_ho_so' => $this->phien_ban_ho_so,
            'thoi_diem_khai_bao' => $this->thoi_diem_khai_bao?->format('Y-m-d'),
            'nguoi_dung' => $this->nguoiDung->only(['id', 'email', 'role', 'trang_thai']),
            'he_du_hoc_mong_muon' => $this->heDuHocMongMuon?->only(['id', 'ma_he', 'ten_he']),
            'nganh_mong_muon' => $this->nganhMongMuon?->only(['id', 'ma_nganh', 'ten_nganh']),
            'khu_vuc_mong_muon' => $this->khuVucMongMuon?->only(['id', 'ma_khu_vuc', 'ten_khu_vuc']),
        ];
    }
}
