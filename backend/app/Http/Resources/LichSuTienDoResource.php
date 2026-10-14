<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LichSuTienDoResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $data = $this->resource->only(['id', 'trang_thai_truoc', 'trang_thai_sau', 'noi_dung_cong_khai_truoc', 'noi_dung_cong_khai_sau']);
        foreach (['ngay_bat_dau_truoc', 'ngay_bat_dau_sau', 'ngay_hoan_thanh_truoc', 'ngay_hoan_thanh_sau', 'created_at'] as $field) {
            $data[$field] = $this->resource->{$field}?->toISOString();
        }
        if ($request->user()->role !== 'STUDENT') {
            $data = [...$data, ...$this->resource->only(['phien_ban', 'nguoi_cap_nhat_id', 'ghi_chu_truoc', 'ghi_chu_sau',
                'ly_do_khong_ap_dung_truoc', 'ly_do_khong_ap_dung_sau', 'ly_do_thay_doi'])];
            $data['nguoi_cap_nhat'] = $this->nguoiCapNhat?->nhanVien?->ho_ten ?? 'Tài khoản #'.$this->nguoi_cap_nhat_id;
        }

        return $data;
    }
}
