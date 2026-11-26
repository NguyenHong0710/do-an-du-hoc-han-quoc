<?php
namespace App\Support;
use App\Models\NguoiDung;

class NhatKyHoSo
{
    public const EVENTS=['LUU_DANH_SACH','YEU_CAU_NOP','YEU_CAU_FILE','TAI_LEN','DUYET','TU_CHOI','YEU_CAU_BO_SUNG','YEU_CAU_BAN_GIAY','NHAN_BAN','BAN_GIAY','DICH_THUAT','CONG_CHUNG','DICH_CONG_CHUNG','CHON_BO_TEM'];
    public static function actor(?NguoiDung $user): string
    {
        return $user?->nhanVien?->ho_ten ?? $user?->hocSinh?->ho_ten ?? match($user?->role){'ADMIN'=>'Quản trị viên','STAFF'=>'Nhân viên HP','STUDENT'=>'Học viên',default=>'HP'};
    }
    public static function technical(?string $text): bool
    {
        return (bool)preg_match('/\[T3_REVIEW|dữ liệu thử nghiệm|sửa riêng.*CCCD|\bsha256\b|\bgiay_to_ho_so\b/iu',$text??'');
    }
    public static function registration(object $event,bool $student): array
    {
        $journeyTitles = ['NOP_HO_SO'=>'Ghi nhận nộp hồ sơ','PHONG_VAN'=>'Cập nhật phỏng vấn','TUYEN_SINH'=>'Ghi nhận kết quả tuyển sinh',
            'INVOICE'=>'Ghi nhận Invoice','CHUNG_TU_HOC_PHI'=>'Tải chứng từ học phí','XAC_NHAN_HOC_PHI'=>'Xác nhận đã nộp học phí',
            'THU_MOI'=>'Ghi nhận Code / Thư mời','NOP_VISA'=>'Ghi nhận nộp visa','KET_QUA_VISA'=>'Ghi nhận kết quả visa',
            'NHAN_VISA'=>'Ghi nhận đã nhận visa','LICH_BAY'=>'Cập nhật lịch bay','XUAT_CANH'=>'Xác nhận đã xuất cảnh'];
        $detail=json_decode($event->detail,true)??[];
        if ($event->action==='XAC_NHAN_HOC_PHI' && ($detail['tuition_state']??null)==='CAN_BO_SUNG') return ['title'=>'Yêu cầu bổ sung chứng từ học phí','notes'=>[]];
        if (isset($journeyTitles[$event->action])) return ['title'=>$journeyTitles[$event->action],'notes'=>[]];
        $detail=json_decode($event->detail,true)??[];
        $states=['DA_NOP'=>'Đã nộp','CHO_PHONG_VAN'=>'Chờ phỏng vấn','DAU'=>'Đã đậu','TRUOT'=>'Trượt'];
        $submission=$event->action==='GHI_NHAN_NOP_THU_CONG';
        $same=($detail['before']??null)===($detail['after']??null);
        $title=$submission ? ($same?'Đính chính ngày nộp':'Ghi nhận nộp hồ sơ')
            : ($same?'Đính chính ngày kết quả ('.($states[$detail['after']]??'Kết quả').')'
                :'Cập nhật kết quả: '.($states[$detail['before']]??'Chưa có kết quả').' → '.($states[$detail['after']]??'Kết quả'));
        $notes=[];
        foreach(['submitted'=>'Ngày nộp','result'=>($detail['after']??null)==='DAU'?'Ngày đậu':'Ngày trượt','interview'=>'Ngày phỏng vấn'] as $key=>$label){
            if(!empty($detail[$key]))$notes[]=$label.': '.\Carbon\CarbonImmutable::parse($detail[$key],'UTC')->setTimezone('Asia/Ho_Chi_Minh')->format('d/m/Y H:i:s').' (giờ Việt Nam)';
        }
        // Automatic correction snapshots stay in immutable history; do not display raw JSON.
        if(!$student && $event->private_note && !str_starts_with($event->private_note,'Cập nhật Bước 04: ') && !self::technical($event->private_note))$notes[]=$event->private_note;
        return ['title'=>$title,'notes'=>$notes];
    }
    public static function document($event): string
    {
        $after=$event->chi_tiet_sau??[];
        if(is_string($after))$after=json_decode($after,true)??[];
        $row=$after['yeu_cau']??[];$state=$event->su_kien==='CONG_CHUNG'?($row['cong_chung']??null):($row['dich_thuat']??$row['cong_chung']??null);
        return match($event->su_kien){
            'LUU_DANH_SACH'=>'Đã cập nhật danh sách giấy tờ',
            'YEU_CAU_FILE'=>'Đã yêu cầu nộp file scan','YEU_CAU_NOP'=>'Đã yêu cầu nộp giấy tờ',
            'TAI_LEN'=>'Đã tải bộ scan','DUYET'=>'Đã duyệt bộ scan','TU_CHOI'=>'Đã từ chối bộ scan',
            'YEU_CAU_BO_SUNG'=>'Đã yêu cầu bổ sung','YEU_CAU_BAN_GIAY'=>'Đã yêu cầu nộp '.($row['so_ban_can_nop']??'').' bản giấy',
            'NHAN_BAN'=>(($row['so_ban_can_nop']??0)>0&&($row['so_ban_da_nhan']??0)>=$row['so_ban_can_nop']&&($row['ban_giay_hop_le']??false)?'Đã nhận đủ ':'Đã tiếp nhận ').($row['so_ban_da_nhan']??'').(isset($row['so_ban_can_nop'])?'/'.$row['so_ban_can_nop']:'').' bản giấy',
            'BAN_GIAY'=>'Đã cập nhật tiếp nhận bản giấy',
            'DICH_THUAT','CONG_CHUNG','DICH_CONG_CHUNG'=>match($state){'COMPLETED'=>'Đã hoàn thành '.($event->su_kien==='DICH_THUAT'?'dịch thuật':($event->su_kien==='CONG_CHUNG'?'công chứng bản dịch':'dịch thuật công chứng')),'PROCESSING'=>'Đã chuyển sang dịch thuật công chứng',default=>'Dịch thuật công chứng: chưa thực hiện'},
            'CHON_BO_TEM'=>'Đã xác định bộ giấy tờ xin tem',default=>'Đã cập nhật giấy tờ',
        };
    }
}
