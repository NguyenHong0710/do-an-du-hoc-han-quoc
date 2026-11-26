<?php

namespace App\Support;

use Illuminate\Support\Collection;

/** Fixed slots; replacement instructions stay on each document. */
class BoTemHoSo
{
    public static function resolve(Collection $docs): array
    {
        $slots = []; $missing = [];
        $labels = ['Học bạ THPT', 'Bằng tốt nghiệp THPT'];
        $explicit = $docs->filter(fn ($doc) => $doc->yeu_cau_nop === true && $doc->thuoc_bo_tem === true);
        foreach (config('buoc03.bo_tem.THPT') as $index => $codes) {
            $matches = $docs->filter(fn ($doc) => $doc->yeu_cau_nop === true && in_array($doc->loaiGiayTo->ma_loai, $codes, true));
            $doc = $matches->count() === 1 ? $matches->first() : null;
            $reasons = [];
            if (!$doc) $reasons[] = $matches->isEmpty() ? 'Thiếu giấy tờ trong danh sách cần nộp.' : 'Có nhiều giấy tờ cùng loại; cần rà soát.';
            // Flag inconsistent legacy choices without rewriting their history.
            if ($doc && $explicit->isNotEmpty() && !$explicit->contains('id', $doc->id)) {
                $reasons[] = 'Bộ tem cũ chưa đủ hai giấy tờ mặc định; cần rà soát.';
                $doc = null;
            }
            $slots[] = ['id' => $doc?->id, 'ten' => $labels[$index], 'thieu' => $reasons];
            foreach ($reasons as $reason) $missing[] = $labels[$index].': '.$reason;
        }
        $ids = array_filter(array_column($slots, 'id'));
        if ($explicit->contains(fn ($doc) => !in_array($doc->id, $ids, true))) {
            $missing[] = 'Bộ tem cũ có giấy tờ ngoài hai mục mặc định; cần rà soát, không tự thay đổi dữ liệu.';
        }
        return ['tai_lieu' => $slots, 'thieu' => $missing];
    }

    public static function completeView(array $set, array $items): array
    {
        $missing = $set['thieu'];
        foreach ($set['tai_lieu'] as &$slot) {
            $item = $slot['id'] ? collect($items)->firstWhere('id', $slot['id']) : null;
            if ($item) {
                foreach (['so_ban_can_nop', 'so_ban_da_nhan', 'ban_giay_hop_le', 'huong_dan_nop'] as $key) $slot[$key] = $item[$key];
                $reasons = $item['thieu'];
                if (($item['so_ban_can_nop'] ?? 0) < 1) $reasons[] = 'Cần xác nhận số bản giấy lớn hơn 0 để xin tem.';
                if (!$item['du_ban']) $reasons[] = 'Chưa nhận đủ bản giấy.';
                if ($item['ban_giay_hop_le'] !== true) $reasons[] = 'Chưa xác nhận bản giấy hợp lệ.';
                $slot['thieu'] = array_values(array_unique([...$slot['thieu'], ...$reasons]));
            }
            $slot['du_dieu_kien'] = $item !== null && !$slot['thieu'];
            foreach ($slot['thieu'] as $reason) $missing[] = $slot['ten'].': '.$reason;
        }
        unset($slot);
        $set['thieu'] = array_values(array_unique($missing));
        $set['du_dieu_kien'] = count($set['tai_lieu']) === 2 && !$set['thieu'];
        return $set;
    }
}
