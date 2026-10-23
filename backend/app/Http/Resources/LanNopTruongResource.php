<?php

namespace App\Http\Resources;

use App\Models\YeuCauGiayToTruong;
use App\Support\RaSoatNopTruong;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class LanNopTruongResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $result = $this->resource->only(['id', 'dang_ky_truong_id', 'so_lan_nop', 'loai', 'nop_luc', 'created_at']);
        if ($request->user()->role !== 'STUDENT') {
            $result += $this->resource->only(['nguoi_xac_nhan_id', 'ghi_chu_noi_bo', 'ma_chong_trung']);
        }
        if ($this->resource->relationLoaded('chiTiet')) {
            $result['chi_tiet'] = $this->chiTiet->map(function ($detail) {
                $snapshot = array_intersect_key($detail->snapshot, array_flip([...YeuCauGiayToTruong::PUBLIC_FIELDS, 'phien_ban', 'ket_qua_ra_soat']));
                if (isset($snapshot['phien_ban'])) {
                    $snapshot['phien_ban'] = array_intersect_key($snapshot['phien_ban'], array_flip(RaSoatNopTruong::VERSION_FIELDS));
                    if (($snapshot['phien_ban']['mime_type']??null) === \App\Support\BoScan::MIME && ($version=\App\Models\PhienBanGiayTo::find($detail->phien_ban_giay_to_id))) {
                        $parts=\App\Support\BoScan::files($version,'giay-to/'.$version->giay_to_ho_so_id);
                        $snapshot['phien_ban']['files']=array_map(fn($part,$index)=>['index'=>$index,...\Illuminate\Support\Arr::only($part,['ten_file_goc','mime_type','kich_thuoc'])],$parts,array_keys($parts));
                    }
                }

                return ['id' => $detail->id, 'yeu_cau_giay_to_truong_id' => $detail->yeu_cau_giay_to_truong_id, 'phien_ban_giay_to_id' => $detail->phien_ban_giay_to_id, 'snapshot' => $snapshot];
            });
        }

        return $result;
    }
}
