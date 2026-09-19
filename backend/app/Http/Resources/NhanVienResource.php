<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class NhanVienResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'nguoi_dung_id' => $this->nguoi_dung_id,
            'ho_ten' => $this->ho_ten,
            'ma_nhan_vien' => $this->ma_nhan_vien,
            'so_dien_thoai' => $this->so_dien_thoai,
            'ngay_vao_lam' => $this->ngay_vao_lam?->format('Y-m-d'),
            'trang_thai' => $this->trang_thai,
            'ghi_chu' => $this->ghi_chu,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'nguoi_dung' => [
                'id' => $this->nguoiDung->id,
                'email' => $this->nguoiDung->email,
                'role' => $this->nguoiDung->role,
                'trang_thai' => $this->nguoiDung->trang_thai,
            ],
        ];
    }
}
