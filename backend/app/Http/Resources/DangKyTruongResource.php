<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DangKyTruongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $program = $this->chuongTrinhTruong;

        return [
            ...$this->resource->only(['id', 'ho_so_du_hoc_id', 'chuong_trinh_truong_id', 'trang_thai', 'created_at', 'updated_at']),
            'ngay_rut' => $this->ngay_rut?->toISOString(),
            'ngay_nop' => $this->ngay_nop?->toISOString(),
            'phien_ban_cap_nhat' => (int) ($this->resource->lich_su_max_id ?? $this->resource->lichSu()->max('id')),
            'ngay_phong_van' => $this->ngay_phong_van?->toISOString(),
            'ngay_ket_qua' => $this->ngay_ket_qua?->toISOString(),
            // Result text is explicitly student-visible, unlike ghi_chu/ly_do_rut.
            'noi_dung_ket_qua' => $this->noi_dung_ket_qua,
            ...($this->resource->getAttribute('trang_thai_phe_duyet') !== null ? ['trang_thai_phe_duyet'=>$this->trang_thai_phe_duyet] : []),
            'ket_thuc_theo_duoi_luc' => $this->ket_thuc_theo_duoi_luc?->toISOString(),
            'thu_tu_uu_tien' => $this->thu_tu_uu_tien,
            'chuong_trinh' => [
                ...$program->only(['id', 'ten_chuong_trinh', 'ma_chuong_trinh', 'nam_tuyen_sinh', 'thang_nhap_hoc']),
                'truong' => $program->truong->only(['id', 'ten_truong']),
                'he_du_hoc' => $program->heDuHoc->only(['id', 'ma_he', 'ten_he']),
                'ngay_mo_don' => $program->ngay_mo_don?->format('Y-m-d'),
                'han_nop_ho_so' => $program->han_nop_ho_so?->format('Y-m-d'),
                'lich_tuyen_sinh' => \App\Support\LichTuyenSinh::describe($program),
            ],
            // Reasons and notes are internal; STUDENT gets an explicit allowlist.
            $this->mergeWhen($request->user()->role !== 'STUDENT', fn () => $this->resource->only([
                'ghi_chu', 'ly_do_rut', 'nguoi_tao_id', 'nguoi_cap_nhat_id',
            ])),
        ];
    }
}
