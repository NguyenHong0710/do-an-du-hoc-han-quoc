<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BoLocGiaoDich
{
    public static function apply($query, Request $request): void
    {
        $data = $request->validate(['page' => 'sometimes|integer|min:1', 'q' => 'nullable|string|max:120',
            'state' => 'nullable|in:CAN_DOI_SOAT,DA_GHI_NHAN,DA_HOAN,CHUA_LIEN_KET', 'mode' => 'nullable|in:simulation,sandbox,live',
            'from' => 'nullable|date_format:Y-m-d', 'to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])]]);
        if ($data['q'] ?? null) $query->where(fn ($q) => $q->where('giao_dich_sepay.ma_thanh_toan', 'like', '%'.$data['q'].'%')
            ->orWhere('giao_dich_sepay.provider_id', $data['q'])->orWhere('giao_dich_sepay.bank_reference', 'like', '%'.$data['q'].'%'));
        if ($data['mode'] ?? null) $query->where('giao_dich_sepay.moi_truong', $data['mode']);
        if ($data['from'] ?? null) $query->where('giao_dich_sepay.giao_dich_luc', '>=', $data['from'].' 00:00:00');
        if ($data['to'] ?? null) $query->where('giao_dich_sepay.giao_dich_luc', '<', \Carbon\CarbonImmutable::parse($data['to'], 'UTC')->addDay()->format('Y-m-d H:i:s'));
        $state = $data['state'] ?? null;
        if ($state === 'CAN_DOI_SOAT') $query->whereIn('giao_dich_sepay.id', DoiSoatThanhToan::unresolved()->select('giao_dich_sepay.id'));
        elseif ($state === 'DA_HOAN') $query->whereIn('giao_dich_sepay.id', DB::table('lich_su_thanh_toan')->where('su_kien', 'DOI_SOAT_HOAN_TOAN_BO')->select('giao_dich_sepay_id'))
            ->whereNotIn('giao_dich_sepay.id', DoiSoatThanhToan::unresolved()->select('giao_dich_sepay.id'));
        elseif ($state === 'CHUA_LIEN_KET') $query->whereNull('giao_dich_sepay.thong_bao_thanh_toan_id');
        elseif ($state) $query->where('giao_dich_sepay.trang_thai', $state);
    }
}
