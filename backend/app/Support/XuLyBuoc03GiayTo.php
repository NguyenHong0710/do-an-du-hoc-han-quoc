<?php
namespace App\Support;
use App\Models\NguoiDung;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
class XuLyBuoc03GiayTo
{
    public static function update(NguoiDung $user, string $hoSo, string $giayTo, array $data): void
    {
        abort_unless(in_array($user->role,['ADMIN','STAFF'],true),403);TiepNhanGiayTo::requireReady();QuyTrinhBuoc03::requireReady();
        DB::transaction(function()use($user,$hoSo,$giayTo,$data){
            $file=QuyenGiayTo::lockFile($user,$hoSo);$doc=$file->giayToHoSo()->whereKey($giayTo)->lockForUpdate()->firstOrFail();
            QuyenGiayTo::revision($doc,(int)$data['phien_ban_cap_nhat']);ChecklistGiayTo::requireSelected($doc);
            $action=$data['thao_tac'];$reason=trim($data['noi_dung']);if($reason==='')self::invalid('Ghi nội dung xác nhận hoặc lý do thay đổi.');
            $fields=['so_ban_can_nop','so_ban_da_nhan','ban_giay_hop_le','dich_thuat','cong_chung','dich_thuat_nguon','cong_chung_nguon'];$before=$doc->only($fields);
            $before['ban_giay']=$doc->banGiay()->orderBy('id')->get()->map(fn($copy)=>$copy->only(['loai_ban','so_can_nop','so_da_nhan','ap_dung']))->all();
            $paper=TiepNhanGiayTo::paper($doc);$rules=TiepNhanGiayTo::rules($doc);
            if($action==='NHAN_BAN'){
                if($paper['so_ban_can_nop']===0 || ($paper['du_ban'] && $paper['ban_giay_hop_le']===true))self::invalid('Giấy tờ đã đủ bản giấy hợp lệ hoặc không yêu cầu bản giấy; không tiếp nhận lại.');
                if(XacNhanDanhSachGiayTo::classify($doc)['nhom']!=='DAT'||!TiepNhanGiayTo::paperRequested($doc))self::invalid('Duyệt file scan và gửi yêu cầu bản giấy trước khi tiếp nhận.');
                if($paper['so_ban_can_nop']===null && isset($data['so_ban_can_nop'])) {
                    $doc->so_ban_can_nop=(int)$data['so_ban_can_nop'];$paper['so_ban_can_nop']=$doc->so_ban_can_nop;
                }
                if(isset($data['ban_giay'])) self::copies($doc,$data['ban_giay'],$data['so_ban_da_nhan'],$paper);
                if($paper['so_ban_can_nop']===null)self::invalid('Lưu số lượng yêu cầu trước khi tiếp nhận. Các bản đã nhận vẫn được giữ.');
                $doc->so_ban_da_nhan=$data['so_ban_da_nhan'];$doc->ban_giay_hop_le=$data['ban_giay_hop_le'];
            }elseif($action==='DICH_CONG_CHUNG'){
                if($rules['can_dich_thuat']!==true && $rules['can_cong_chung']!==true)self::invalid('Giấy tờ không áp dụng dịch thuật công chứng.');
                if(XacNhanDanhSachGiayTo::classify($doc)['nhom']!=='DAT'||!$paper['du_ban']||$paper['so_ban_can_nop']<1||$paper['ban_giay_hop_le']!==true||!$paper['dung_loai_xu_ly'])self::invalid('Chỉ xử lý giấy tờ đã duyệt scan và nhận đủ bản giấy hợp lệ.');
                foreach(['dich_thuat','cong_chung'] as $field)if($rules['can_'.$field]===true){
                    $doc->$field=$data['trang_thai'];$doc->{$field.'_nguon'}=$data['trang_thai']==='NOT_STARTED'?null:QuyTrinhBuoc03::documentSource($doc);
                }
            }else{
                $field=$action==='DICH_THUAT'?'dich_thuat':'cong_chung';
                if($rules['can_'.$field]!==true)self::invalid('Công đoạn không áp dụng hoặc quy định HP cho loại giấy tờ chưa được xác nhận.');
                if($data['trang_thai']!=='NOT_STARTED'){
                    if(XacNhanDanhSachGiayTo::classify($doc)['nhom']!=='DAT')self::invalid('File scan phải được duyệt trước khi HP xử lý.');
                    if(!$paper['du_ban']||$paper['so_ban_can_nop']<1||$paper['ban_giay_hop_le']!==true||!$paper['dung_loai_xu_ly'])self::invalid('HP chỉ xử lý khi đã nhận đủ bản giấy và xác nhận bản gốc/bản sao công chứng hợp lệ theo hướng dẫn.');
                    if($field==='cong_chung'&&$rules['can_dich_thuat']===true&&($doc->dich_thuat!=='COMPLETED'||$doc->dich_thuat_nguon!==QuyTrinhBuoc03::documentSource($doc)))self::invalid('Hoàn thành và xác nhận bản dịch hiện hành trước khi công chứng bản dịch.');
                }
                $doc->$field=$data['trang_thai'];$doc->{$field.'_nguon'}=$data['trang_thai']==='NOT_STARTED'?null:QuyTrinhBuoc03::documentSource($doc);
            }
            $after=$doc->only($fields);
            $after['ban_giay']=$doc->banGiay()->orderBy('id')->get()->map(fn($copy)=>$copy->only(['loai_ban','so_can_nop','so_da_nhan','ap_dung']))->all();
            if($before===$after)return;
            $doc->nguoi_cap_nhat_id=$user->id;$doc->save();
            if($action==='NHAN_BAN') TiepNhanGiayTo::requestPaperAfterApproval($doc,$user);
            TiepNhanGiayTo::history($doc,$user,$action,$before,$action==='NHAN_BAN'?[...$after,'so_ban_can_nop'=>$paper['so_ban_can_nop'],'tiep_nhan_theo_lo'=>isset($data['ban_giay'])]:$after,$reason,trim($data['ghi_chu_noi_bo']??'')?:null);
        },3);
    }
    private static function copies($doc, array $copies, int $total, array $paper): void
    {
        $old=$doc->banGiay()->orderBy('id')->lockForUpdate()->get()->keyBy('loai_ban');
        $types=array_column($copies,'loai_ban');
        foreach($types as $type) LoaiBanGiay::validate($type);
        if(count(array_unique($types))!==count($types))self::invalid('Mỗi loại bản sao chỉ được nhập một dòng.');
        if($total>10000 || $total<($paper['so_ban_da_nhan']??0))self::invalid('Nhập tổng số bản đã nhận; không được làm mất số bản đã ghi nhận trước đó.');
        foreach($old as $type=>$copy)if($copy->ap_dung && !in_array($type,$types,true))self::invalid('Phải giữ thông tin loại bản đã có: '.$type.'.');
        foreach($copies as $copy){
            $previous=$old->get($copy['loai_ban']);
            if(!$previous && !in_array($copy['loai_ban'],['BAN_GOC','BAN_SAO_CONG_CHUNG','BAN_SAO'],true))self::invalid('Chọn bản gốc, bản sao công chứng hoặc bản sao.');
            if($previous && $copy['so_da_nhan']<($previous->so_da_nhan??0))self::invalid('Số bản thực nhận không được nhỏ hơn số đã lưu.');
            if($previous && $previous->so_can_nop!==null && ($copy['so_can_nop']??null)!==$previous->so_can_nop)self::invalid('Giữ yêu cầu riêng của loại bản đã có.');
            $record=$previous??$doc->banGiay()->make(['loai_ban'=>$copy['loai_ban']]);
            $record->fill(['so_can_nop'=>$copy['so_can_nop']??null,'so_da_nhan'=>$copy['so_da_nhan'],'ap_dung'=>true]);
            if($record->isDirty())$record->save();
        }
    }

    public static function stampSet(NguoiDung $user,string $hoSo,string $group,array $revisions):void
    {
        abort_unless(in_array($user->role,['ADMIN','STAFF'],true),403);TiepNhanGiayTo::requireReady();
        DB::transaction(function()use($user,$hoSo,$group,$revisions){
            $file=QuyenGiayTo::lockFile($user,$hoSo);$docs=$file->giayToHoSo()->with('loaiGiayTo')->orderBy('id')->lockForUpdate()->get();
            $ids=array_column($revisions,'id');sort($ids);if($ids!==$docs->pluck('id')->all())QuyenDangKyTruong::loi('Danh sách đã thay đổi. Hãy tải lại.');
            $revisions=collect($revisions)->keyBy('id');foreach($docs as $doc)QuyenGiayTo::revision($doc,(int)$revisions[$doc->id]['phien_ban_cap_nhat']);
            foreach($docs as $doc)if($doc->thuoc_bo_tem===true&&TiepNhanGiayTo::stampGroup($doc)===null)self::invalid('Dữ liệu cũ có giấy tờ gắn bộ tem không phù hợp. Cần xử lý riêng; không tự thay đổi dữ liệu này.');
            $pair=config('buoc03.bo_tem.THPT');if($group!=='THPT')self::invalid('Giữ hai mục Học bạ THPT và Bằng tốt nghiệp THPT; ghi yêu cầu thay thế tại từng giấy tờ.');
            $chosen=[];foreach($pair as $codes){$matches=$docs->filter(fn($d)=>$d->yeu_cau_nop===true&&in_array($d->loaiGiayTo->ma_loai,$codes,true));if($matches->count()!==1)self::invalid('Danh sách đã lưu phải có đúng hai giấy tờ của bộ tem được chọn.');$chosen[]=$matches->first()->id;}
            foreach($docs as $doc){$next=in_array($doc->id,$chosen,true);if($doc->thuoc_bo_tem===$next)continue;$before=$doc->thuoc_bo_tem;$doc->thuoc_bo_tem=$next;$doc->nguoi_cap_nhat_id=$user->id;$doc->save();TiepNhanGiayTo::history($doc,$user,'CHON_BO_TEM',['thuoc_bo_tem'=>$before],['thuoc_bo_tem'=>$next],'HP xác định bộ giấy tờ xin tem '.$group.'.');}
        },3);
    }
    private static function invalid(string $message):never {throw ValidationException::withMessages(['giay_to'=>$message]);}
}
