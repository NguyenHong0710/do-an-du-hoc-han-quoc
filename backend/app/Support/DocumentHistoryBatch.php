<?php

namespace App\Support;

use App\Models\LichSuGiayTo;
use Illuminate\Support\Collection;

/** A fresh, local read for one review; never retained on models or across writes. */
final class DocumentHistoryBatch
{
    private array $evidence = [];
    private Collection $paperRequests;

    public static function forDocuments(Collection $documents): self
    {
        $batch = new self();
        $batch->paperRequests = collect();
        $ids = $documents->modelKeys();
        foreach ($ids as $id) $batch->evidence[$id] = ['source_id' => null, 'stamp_id' => null, 'paper_id' => null];
        if (!$ids) return $batch;

        // Keep the original locking/current-read semantics. A plain eager-loaded
        // snapshot can be stale after waiting for the dossier's transaction lock.
        $rows = LichSuGiayTo::query()->whereIn('giay_to_ho_so_id', $ids)
            ->whereIn('su_kien', ['NHAN_BAN', 'TAI_LEN', 'CHON_YEU_CAU', 'LUU_DANH_SACH', 'YEU_CAU_BAN_GIAY', 'CHON_BO_TEM'])
            ->select('giay_to_ho_so_id')
            ->selectRaw("MAX(CASE WHEN su_kien IN ('NHAN_BAN','TAI_LEN','CHON_YEU_CAU','LUU_DANH_SACH','YEU_CAU_BAN_GIAY') THEN id END) AS source_id")
            ->selectRaw("MAX(CASE WHEN su_kien = 'CHON_BO_TEM' THEN id END) AS stamp_id")
            ->selectRaw("MAX(CASE WHEN su_kien = 'YEU_CAU_BAN_GIAY' THEN id END) AS paper_id")
            ->groupBy('giay_to_ho_so_id')->orderBy('giay_to_ho_so_id')->sharedLock()->get();
        foreach ($rows as $row) {
            foreach (['source_id', 'stamp_id', 'paper_id'] as $field) {
                $batch->evidence[$row->giay_to_ho_so_id][$field] = $row->$field === null ? null : (int) $row->$field;
            }
        }
        $paperIds = array_filter(array_column($batch->evidence, 'paper_id'));
        if ($paperIds) {
            $batch->paperRequests = LichSuGiayTo::whereKey($paperIds)
                ->select(['id', 'giay_to_ho_so_id', 'chi_tiet_sau'])->orderBy('id')->sharedLock()->get()->keyBy('giay_to_ho_so_id');
        }
        return $batch;
    }

    public function sourceId($doc): ?int { return $this->evidence[$doc->id]['source_id']; }
    public function stampId($doc): ?int { return $this->evidence[$doc->id]['stamp_id']; }
    public function paperRequest($doc): ?LichSuGiayTo { return $this->paperRequests->get($doc->id); }
}
