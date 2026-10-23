<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PhienBanGiayToResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $files = $this->mime_type === \App\Support\BoScan::MIME ? \App\Support\BoScan::files($this->resource,
            $this->giay_to_ho_so_id ? 'giay-to/'.$this->giay_to_ho_so_id : 'yeu-cau-truong/'.$this->yeu_cau_giay_to_truong_id) : [$this->resource->only(['ten_file_goc','mime_type','kich_thuoc'])];
        return ['files'=>array_map(fn($f,$i)=>['index'=>$i,...\Illuminate\Support\Arr::only($f,['ten_file_goc','mime_type','kich_thuoc'])],$files,array_keys($files)),...$this->resource->only(['id', 'so_phien_ban', 'ten_file_goc', 'mime_type', 'kich_thuoc', 'created_at',
            'trang_thai_duyet', 'duyet_luc', 'ly_do_tu_choi']),
            'nguoi_tai_len' => \App\Support\NhatKyHoSo::actor($this->nguoiTaiLen),
            ...($request->user()->role !== 'STUDENT' ? $this->resource->only(['nguoi_tai_len_id', 'nguoi_duyet_id']) : [])];
    }
}
