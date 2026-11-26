<?php

namespace App\Support;

use App\Models\HoSoDuHoc;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class QuyTrinhBuoc03
{
    // Stored catalog IDs/order remain intact. The effective workflow orders yellow before purple.
    public const ORDER = ['CHUAN_BI_GIAY_TO', 'DICH_THUAT_HO_SO', 'XIN_TEM_VANG', 'XIN_TEM_TIM', 'HOAN_THIEN_HO_SO'];
    public const MANUAL = ['XIN_TEM_VANG', 'XIN_TEM_TIM'];

    public static function ready(): bool
    {
        return TiepNhanGiayTo::ready() && Schema::hasColumns('ban_giay_ho_so', ['giay_to_ho_so_id', 'loai_ban', 'so_can_nop', 'so_da_nhan', 'ap_dung'])
            && Schema::hasColumns('giay_to_ho_so', ['cau_hinh_ban_giay_luc', 'can_dich_thuat', 'can_cong_chung', 'thuoc_bo_tem',
                'dich_thuat', 'cong_chung', 'dich_thuat_nguon', 'cong_chung_nguon'])
            && Schema::hasColumns('lich_su_giay_to', ['chi_tiet_truoc', 'chi_tiet_sau'])
            && Schema::hasColumn('tien_do_ho_so', 'bang_chung_buoc03')
            && Schema::hasColumns('lich_su_tien_do_ho_so', ['bang_chung_buoc03_truoc', 'bang_chung_buoc03_sau']);
    }

    public static function requireReady(): void
    {
        if (! self::ready()) {
            QuyenDangKyTruong::loi('Quy trình Bước 03 mới chưa được triển khai database. Chưa xác định điều kiện hoàn thành; cần quản trị viên phê duyệt migration.', 503);
        }
    }

    private static function digest(mixed $value): string
    {
        return hash_hmac('sha256', json_encode($value, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), config('app.key'));
    }

    public static function documentSource($doc): string
    {
        return self::digest([$doc->only(['id', 'phien_ban_hien_tai_id']), TiepNhanGiayTo::rules($doc),
            \Illuminate\Support\Arr::only(TiepNhanGiayTo::paper($doc), ['so_ban_can_nop','so_ban_da_nhan','huong_dan_nop','ban_giay_hop_le']),
            $doc->lichSu()->whereIn('su_kien', ['NHAN_BAN','TAI_LEN','CHON_YEU_CAU','LUU_DANH_SACH','YEU_CAU_BAN_GIAY'])->sharedLock()->max('id')]);
    }

    public static function review(HoSoDuHoc $file): array
    {
        if (! self::ready()) {
            return ['san_sang' => false, 'hoan_thanh' => false, 'items' => [], 'buoc' => [],
                'thieu' => ['Chưa xác định: chưa triển khai cấu trúc dữ liệu Bước 03 mới.']];
        }
        // Submission can wait on the dossier lock after InnoDB has established a
        // snapshot. Re-read the evidence currently committed, not that older view.
        $docs = $file->giayToHoSo()->with(['loaiGiayTo','phienBanHienTai'=>fn($q)=>$q->sharedLock(),'banGiay'=>fn($q)=>$q->sharedLock()])->withMax('lichSu','id')
            ->withMax(['lichSu as hoan_tat_giay_to_luc' => fn ($q) => $q->whereIn('su_kien', ['DUYET', 'NHAN_BAN', 'DICH_CONG_CHUNG', 'DICH_THUAT', 'CONG_CHUNG', 'LUU_DANH_SACH', 'CHON_YEU_CAU'])], 'created_at')->orderBy('id')->sharedLock()->get();
        $stampSet = BoTemHoSo::resolve($docs);
        $stampIds = array_values(array_filter(array_column($stampSet['tai_lieu'], 'id')));
        $progress = $file->tienDoHoSo()->with('giaiDoanHoSo')->sharedLock()->get()->keyBy(fn ($row) => $row->giaiDoanHoSo->ma_giai_doan);
        $items=[];$allEvidence=[];$stampEvidence=[];$paperMissing=[];$processMissing=[];$stampMissing=[];
        $membershipKnown=!$stampSet['thieu'];$processingCount=0;$received=false;$selectedCount=0;
        foreach($docs as $doc){
            $view=TiepNhanGiayTo::view($doc);$selected=$doc->yeu_cau_nop===true;$name=$doc->loaiGiayTo->ten_loai;
            $source=self::documentSource($doc);$missing=[];$processing=[];$effective=[];$stale=[];
            foreach(['dich_thuat'=>'Dịch thuật','cong_chung'=>'Công chứng bản dịch'] as $key=>$label){
                $required=$view['can_'.$key];
                $effective[$key]=!$selected||$required===false?'NOT_APPLICABLE':($required===null?null:($doc->$key??'NOT_STARTED'));
                $stale[$key]=$selected&&$required===true&&in_array($doc->$key,['PROCESSING','COMPLETED'],true)&&$doc->{$key.'_nguon'}!==$source;
                if($stale[$key])$effective[$key]='NOT_STARTED';
                if($selected&&$required===null)$processing[]='Chưa có quy định HP cho loại giấy tờ này.';
                elseif($selected&&$required===true){$processingCount++;if($effective[$key]!=='COMPLETED')$processing[]=$stale[$key]?$label.': giấy tờ đã thay đổi, HP cần kiểm tra lại.':$label.': chưa hoàn thành.';}
            }
            if($selected){
                $selectedCount++;
                if(!$view['scan_da_duyet'])$missing[]='File scan chưa được duyệt.';
                if($view['so_ban_can_nop']===null)$missing[]='Chưa xác nhận số lượng bản giấy.';
                elseif(!$view['du_ban'])$missing[]='Chưa nhận đủ bản giấy.';
                if($view['so_ban_can_nop']>0&&$view['ban_giay_hop_le']!==true)$missing[]='Chưa xác nhận bản giấy hợp lệ theo hướng dẫn.';
                if($view['can_ra_soat_ban_cu'])$missing[]='Cần đối chiếu số bản đã nhận trong dữ liệu cũ; không yêu cầu nộp lại tự động.';
                $received=$received||$doc->phien_ban_hien_tai_id||($view['so_ban_da_nhan']??0)>0;
            }
            $eligible=TiepNhanGiayTo::stampGroup($doc)!==null;
            $inStampSet=in_array($doc->id,$stampIds,true);
            $invalidStamp=$doc->thuoc_bo_tem===true&&!$eligible;
            $evidence=[$doc->id,$selected,$source,$doc->only(['trang_thai','noi_dung_yeu_cau_bo_sung','dich_thuat','cong_chung','dich_thuat_nguon','cong_chung_nguon','thuoc_bo_tem']),$doc->phienBanHienTai?->only(['id','sha256','trang_thai_duyet','duyet_luc']),$doc->lichSu()->where('su_kien','CHON_BO_TEM')->sharedLock()->max('id')];
            if($selected)$allEvidence[]=$evidence;
            if($selected&&$inStampSet&&$eligible){
                $stampEvidence[]=$evidence;
                foreach([...$missing,...$processing] as $reason)$stampMissing[]=$name.': '.$reason;
            }
            foreach($missing as $reason)$paperMissing[]=$name.': '.$reason;
            foreach(array_unique($processing) as $reason)$processMissing[]=$name.': '.$reason;
            $items[]=['id'=>$doc->id,'ten_loai'=>$name,'phien_ban_cap_nhat'=>(int)($doc->lich_su_max_id??0),'yeu_cau_nop'=>$doc->yeu_cau_nop,
                ...$view,'da_cau_hinh'=>$view['so_ban_can_nop']!==null,'thuoc_bo_tem'=>$selected&&$eligible&&$inStampSet,
                'canh_bao_tem_cu'=>$invalidStamp,'dich_thuat'=>$effective['dich_thuat'],'cong_chung'=>$effective['cong_chung'],
                'can_ra_soat_xu_ly'=>in_array(true,$stale,true),'trang_thai_nhan'=>$view['trang_thai_ban_giay_hieu_luc'],
                'thieu'=>array_values(array_unique([...$missing,...$processing]))];
        }
        if(!$selectedCount)$paperMissing[]='Chưa có giấy tờ trong danh sách đã lưu.';
        $stampSet = BoTemHoSo::completeView($stampSet, $items);
        $stampMissing = $stampSet['thieu'];
        $paperHash = self::digest([$file->id, $stampEvidence]);
        // Missing default documents must never waive either stamp.
        $noStamps = false;
        $yellow = $progress->get('XIN_TEM_VANG');
        $purple = $progress->get('XIN_TEM_TIM');
        $final = $progress->get('HOAN_THIEN_HO_SO');
        $yellowValid = $noStamps || ($yellow?->trang_thai === 'COMPLETED' && $yellow->ngay_bat_dau && $yellow->ngay_hoan_thanh && $yellow->ngay_bat_dau->lte($yellow->ngay_hoan_thanh) && ! $yellow->ngay_hoan_thanh->isFuture() && $yellow->bang_chung_buoc03 === $paperHash && ! $stampMissing);
        $purpleHash = self::digest([$paperHash, $yellow?->phien_ban, $yellow?->bang_chung_buoc03]);
        $purpleValid = $noStamps || ($purple?->trang_thai === 'COMPLETED' && $purple->ngay_bat_dau && $purple->ngay_hoan_thanh && $purple->ngay_bat_dau->lte($purple->ngay_hoan_thanh) && ! $purple->ngay_hoan_thanh->isFuture() && $yellow?->ngay_hoan_thanh && $purple->ngay_bat_dau->gte($yellow->ngay_hoan_thanh) && $purple->bang_chung_buoc03 === $purpleHash && $yellowValid);
        $finalHash = self::digest([$file->id, $allEvidence, $yellow?->phien_ban, $purple?->phien_ban, $yellowValid, $purpleValid]);
        $finalMissing = [...$paperMissing, ...$processMissing, ...$stampMissing];
        if (! $yellowValid) $finalMissing[] = 'Bộ hồ sơ chưa hoàn thành tem vàng hợp lệ.';
        if (! $purpleValid) $finalMissing[] = 'Bộ hồ sơ chưa hoàn thành tem tím hợp lệ.';
        // Derived from current evidence for every role and every submission gate.
        // GET never rewrites the old manual row or any downstream records/history.
        $finalValid = ! $finalMissing;
        $completedAt = null;
        if ($finalValid) {
            $dates = [$purple->ngay_hoan_thanh->toISOString()];
            foreach ($docs->where('yeu_cau_nop', true) as $doc) {
                foreach ([$doc->hoan_tat_giay_to_luc, $doc->phienBanHienTai?->duyet_luc] as $date) {
                    if ($date) $dates[] = \Carbon\CarbonImmutable::parse($date)->toISOString();
                }
            }
            $completedAt = max($dates);
        }
        foreach ($items as &$item) {
            $item['hoan_thanh'] = $item['yeu_cau_nop'] === true && !$item['thieu'] && !$item['canh_bao_tem_cu']
                && ($item['nhom_tem'] === null || $membershipKnown)
                && (!$item['thuoc_bo_tem'] || $purpleValid);
            $required=[];foreach(['dich_thuat','cong_chung'] as $field)if($item['can_'.$field]===true)$required[]=$item[$field];
            $item['dich_thuat_cong_chung']=!$required?'NOT_APPLICABLE':(count(array_filter($required,fn($s)=>$s==='COMPLETED'))===count($required)?'COMPLETED':(array_intersect($required,['PROCESSING','COMPLETED'])?'PROCESSING':'NOT_STARTED'));
            $item['co_the_dich_cong_chung']=$item['yeu_cau_nop']===true && (bool)$required && $item['scan_da_duyet'] && $item['du_ban'] && $item['so_ban_can_nop']>0 && $item['ban_giay_hop_le']===true && $item['dung_loai_xu_ly'];
            if ($item['hoan_thanh']) $item['hanh_dong_chinh'] = null;
        }
        unset($item);
        $step = static function ($row, string $hash, array $missing, bool $na = false): array {
            $state = $row?->trang_thai ?? 'NOT_STARTED';
            $stale = ! $na && (($state === 'NOT_APPLICABLE')
                || (in_array($state, ['PROCESSING', 'COMPLETED'], true) && ($row?->bang_chung_buoc03 !== $hash || $missing)));
            return ['trang_thai' => $na ? 'NOT_APPLICABLE' : ($stale ? 'NEEDS_SUPPLEMENT' : $state),
                'can_ra_soat_lai' => (bool) $stale, 'thieu' => array_values(array_unique($missing)), 'id' => $row?->id,
                'ngay_hoan_thanh' => $row?->ngay_hoan_thanh?->toISOString()];
        };
        $steps = [
            'CHUAN_BI_GIAY_TO' => ['trang_thai' => $docs->isEmpty() || collect($items)->contains('trang_thai_nhan', 'CHUA_XAC_DINH') ? null : (! $paperMissing ? 'COMPLETED' : ($received ? 'PROCESSING' : 'NOT_STARTED')), 'thieu' => $paperMissing],
            'DICH_THUAT_HO_SO' => ['trang_thai' => $docs->isEmpty() || collect($items)->contains(fn ($i) => $i['dich_thuat'] === null || $i['cong_chung'] === null) ? null : ($processMissing ? (collect($items)->contains(fn ($i) => $i['dich_thuat'] === 'NEEDS_SUPPLEMENT' || $i['cong_chung'] === 'NEEDS_SUPPLEMENT') ? 'NEEDS_SUPPLEMENT' : (collect($items)->contains(fn ($i) => in_array($i['dich_thuat'], ['PROCESSING', 'COMPLETED'], true) || in_array($i['cong_chung'], ['PROCESSING', 'COMPLETED'], true)) ? 'PROCESSING' : 'NOT_STARTED')) : ($processingCount ? 'COMPLETED' : 'NOT_APPLICABLE')), 'thieu' => $processMissing],
            'XIN_TEM_VANG' => $step($yellow, $paperHash, $stampMissing, $noStamps),
            'XIN_TEM_TIM' => $step($purple, $purpleHash, [...$stampMissing, ...($yellowValid ? [] : ['Phải hoàn thành tem vàng hợp lệ trước.'])], $noStamps),
            'HOAN_THIEN_HO_SO' => [
                'id' => $final?->id,
                'trang_thai' => $finalValid ? 'COMPLETED' : ($final?->trang_thai === 'COMPLETED' || ($yellow?->trang_thai === 'COMPLETED' && ! $yellowValid) || ($purple?->trang_thai === 'COMPLETED' && ! $purpleValid) ? 'NEEDS_SUPPLEMENT' : ($received ? 'PROCESSING' : 'NOT_STARTED')),
                'ngay_hoan_thanh' => $completedAt,
                'can_ra_soat_lai' => false,
                'thieu' => array_values(array_unique($finalMissing)),
            ],
        ];
        return ['hoan_thien_tu_dong' => ['giay_to_day_du' => ! $paperMissing && ! $processMissing, 'tem_vang_hop_le' => $yellowValid, 'tem_tim_hop_le' => $purpleValid], 'bo_tem' => $stampSet, 'san_sang' => true, 'hoan_thanh' => $finalValid, 'items' => $items, 'buoc' => $steps,
            'thieu' => array_values(array_unique($finalMissing)),
            // Only used inside backend transactions; never include hashes in the public projection.
            '_hash' => ['XIN_TEM_VANG' => $paperHash, 'XIN_TEM_TIM' => $purpleHash, 'HOAN_THIEN_HO_SO' => $finalHash]];
    }

    public static function publicReview(HoSoDuHoc $file, bool $student = false): array
    {
        $result = self::review($file);
        unset($result['_hash']);
        if ($student) {
            $result['items'] = array_values(array_map(function ($item) { unset($item['ban_cu'], $item['canh_bao_tem_cu']); return $item; }, array_filter($result['items'], fn ($item) => $item['yeu_cau_nop'] === true)));
        }
        return $result;
    }

    public static function evidenceFor(HoSoDuHoc $file, string $code, string $state): ?string
    {
        self::requireReady();
        if (! in_array($code, self::MANUAL, true)) self::invalid('Hoàn thiện hồ sơ được xác định tự động từ giấy tờ và kết quả tem; không cập nhật thủ công.');
        if ($state === 'NOT_APPLICABLE') self::invalid('Không miễn thủ công công đoạn Bước 03. Hãy cấu hình yêu cầu giấy tờ; hệ thống tự xác định công đoạn không áp dụng.');
        if (! in_array($state, ['PROCESSING', 'COMPLETED'], true)) return null;
        $review = self::review($file);
        $step = $review['buoc'][$code] ?? null;
        if (! $step || $step['trang_thai'] === 'NOT_APPLICABLE') self::invalid('Công đoạn không áp dụng với cấu hình hiện tại.');
        if ($step['thieu']) self::invalid('Còn '.count($step['thieu']).' điều kiện chưa đạt. Mở Bước 03 để xem chi tiết.');
        if ($code === 'XIN_TEM_TIM') {
            $yellow = $file->tienDoHoSo()->whereHas('giaiDoanHoSo', fn ($q) => $q->where('ma_giai_doan', 'XIN_TEM_VANG'))->first();
            if (! $yellow?->ngay_hoan_thanh) self::invalid('Chưa có ngày hoàn thành tem vàng.');
        }
        return $review['_hash'][$code];
    }

    public static function requireComplete(HoSoDuHoc $file, ?string $submittedAt = null): void
    {
        self::requireReady();
        $review = self::review($file);
        if (! $review['hoan_thanh']) self::invalid('Chưa được bắt đầu/nộp hồ sơ cho trường: Bước 03 chưa hoàn thành hợp lệ. Xem các việc còn thiếu tại Bước 03.');
        if ($submittedAt && \Carbon\CarbonImmutable::parse($submittedAt)->lt(\Carbon\CarbonImmutable::parse($review['buoc']['HOAN_THIEN_HO_SO']['ngay_hoan_thanh']))) {
            self::invalid('Ngày nộp/bắt đầu Bước 04 không được trước ngày hoàn thành Bước 03.');
        }
    }

    private static function invalid(string $message): never
    {
        throw ValidationException::withMessages(['buoc_03' => $message]);
    }
}
