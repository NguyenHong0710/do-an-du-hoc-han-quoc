<?php
namespace App\Support;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class NghiemThuSePay
{
    public static function view(object $probe, bool $lock=false): array
    {
        $q=DB::table('giao_dich_sepay')->where('moi_truong',$probe->moi_truong)->where('ma_thanh_toan',$probe->ma)->orderBy('id')->limit(3);
        if($lock) $q->lockForUpdate();
        $rows=$q->get(['id','provider_id','bank_reference','vnd','gateway','tai_khoan','chieu','giao_dich_luc','trang_thai','ly_do']);
        $state=CarbonImmutable::parse($probe->het_han_luc,'UTC')->isPast() ? 'HET_HAN' : 'CHO_WEBHOOK';
        if($rows->count()>0) {
            $r=$rows->first();
            $valid=$rows->count()===1 && $r->ly_do==='ACCEPTANCE_ONLY' && $r->trang_thai==='CAN_DOI_SOAT'
                && $r->bank_reference && $r->chieu==='in' && $r->gateway===$probe->gateway && $r->tai_khoan===$probe->tai_khoan
                && (string)$r->vnd==='5000' && (int)$probe->vnd===5000
                && $r->giao_dich_luc >= $probe->tao_luc && $r->giao_dich_luc <= $probe->het_han_luc
                && CarbonImmutable::parse($r->giao_dich_luc,'UTC')->lte(now('UTC')->addMinutes(5));
            $state=$valid ? ($probe->giao_dich_xac_minh_id===$r->id ? 'DA_XAC_MINH_MB' : 'DA_NHAN_WEBHOOK') : 'CAN_KIEM_TRA';
        }
        return ['id'=>$probe->id,'ma'=>$probe->ma,'moi_truong'=>$probe->moi_truong,'vnd'=>'5000',
            'tai_khoan'=>$probe->tai_khoan,'gateway'=>$probe->gateway,'tao_luc'=>$probe->tao_luc,'het_han_luc'=>$probe->het_han_luc,
            'trang_thai'=>$state,'giao_dich'=>$rows->toArray(),'nguoi_xac_minh_id'=>$probe->nguoi_xac_minh_id,
            'xac_minh_luc'=>$probe->xac_minh_luc,'bang_chung_mb'=>$probe->bang_chung_mb,'tru_cong_no_hoc_vien'=>false];
    }
}
