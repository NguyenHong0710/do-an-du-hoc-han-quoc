<?php

namespace App\Http\Resources;

use App\Support\PhienBanThongTinHoSo;
use App\Support\XacNhanDanhSachGiayTo;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class HoSoDuHocResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = $this->nhanVien;

        return [
            ...$this->resource->only(['id', 'ma_ho_so', 'hoc_sinh_id', 'nhan_vien_id', 'chuong_trinh_truong_id', 'trang_thai', 'ghi_chu', 'created_at', 'updated_at']),
            'ngay_bat_dau' => $this->ngay_bat_dau?->format('Y-m-d'),
            'ma_cap_nhat' => $this->whenLoaded('ghiChuHoSo', fn () => PhienBanThongTinHoSo::token($this->resource, (int) $this->ghiChuHoSo->max('id'))),
            'hoc_sinh' => ['id' => $this->hocSinh->id, 'ho_ten' => $this->hocSinh->ho_ten, 'email' => $this->hocSinh->nguoiDung->email],
            'nhan_vien' => $staff ? ['id' => $staff->id, 'ho_ten' => $staff->ho_ten, 'ma_nhan_vien' => $staff->ma_nhan_vien,
                'du_dieu_kien' => $staff->trang_thai === 'DANG_LAM' && $staff->nguoiDung->role === 'STAFF' && $staff->nguoiDung->trang_thai === 'HOAT_DONG'] : null,
            'chuong_trinh_truong' => $this->chuongTrinhTruong?->only(['id', 'ten_chuong_trinh', 'ma_chuong_trinh']),
            'so_giay_to' => $this->giay_to_ho_so_count,
            'so_buoc_tien_do' => $this->tien_do_ho_so_count,
            'ghi_chu_ho_so' => $this->whenLoaded('ghiChuHoSo', fn () => $this->ghiChuHoSo
                ->reject(fn ($note) => str_starts_with($note->noi_dung, XacNhanDanhSachGiayTo::MARKER))
                ->values()->map(fn ($note) => [
                    'id' => $note->id, 'noi_dung' => $note->noi_dung, 'nguoi_tao' => $note->nguoiTao->email,
                    'cho_hoc_sinh_xem' => $note->cho_hoc_sinh_xem, 'created_at' => $note->created_at,
                ])),
        ];
    }
}
