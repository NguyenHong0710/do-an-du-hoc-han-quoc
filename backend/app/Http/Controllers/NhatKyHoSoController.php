<?php
namespace App\Http\Controllers;
use App\Models\NguoiDung;
use App\Support\NhatKyHoSo;
use App\Support\QuyenDangKyTruong;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NhatKyHoSoController extends Controller
{
    public function index(Request $request,string $hoSo)
    {
        $request->validate(['page'=>['sometimes','integer','min:1']]);
        $file=QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);$student=$request->user()->role==='STUDENT';
        $docs=DB::table('lich_su_giay_to as h')->join('giay_to_ho_so as d','d.id','=','h.giay_to_ho_so_id')->join('loai_giay_to as l','l.id','=','d.loai_giay_to_id')
            ->where('d.ho_so_du_hoc_id',$file->id)->whereIn('h.su_kien',NhatKyHoSo::EVENTS)
            ->when($student,fn($q)=>$q->where('d.yeu_cau_nop',true))
            ->where(fn($q)=>$q->whereNull('h.ghi_chu_noi_bo')->orWhere('h.ghi_chu_noi_bo','not like','%dữ liệu thử nghiệm%'))
            ->selectRaw("'document' as source,h.id,h.su_kien as action,l.ten_loai as label,h.nguoi_thuc_hien_id as actor,h.created_at,h.noi_dung_cong_khai as public_note,h.ghi_chu_noi_bo as private_note,h.chi_tiet_sau as detail");
        $stageAction=\App\Support\Buoc02::ready() ? 'COALESCE(h.su_kien,h.trang_thai_sau)' : 'h.trang_thai_sau';
        $stages=DB::table('lich_su_tien_do_ho_so as h')->join('tien_do_ho_so as t','t.id','=','h.tien_do_ho_so_id')->join('giai_doan_ho_so as g','g.id','=','t.giai_doan_ho_so_id')
            ->where('h.ho_so_du_hoc_id',$file->id)->selectRaw("'stage' as source,h.id,{$stageAction} as action,CASE WHEN g.ma_giai_doan = 'DICH_THUAT_HO_SO' THEN 'Dịch thuật công chứng' ELSE g.ten_giai_doan END as label,h.nguoi_cap_nhat_id as actor,h.created_at,h.noi_dung_cong_khai_sau as public_note,h.ghi_chu_sau as private_note,NULL as detail");
        $notes=DB::table('ghi_chu_ho_so as h')->where('h.ho_so_du_hoc_id',$file->id)->when($student,fn($q)=>$q->where('h.cho_hoc_sinh_xem',true))
            ->where('h.noi_dung','not like','[T3_REVIEW%')->where('h.noi_dung','not like','%dữ liệu thử nghiệm%')
            ->selectRaw("'note' as source,h.id,'' as action,'' as label,h.nguoi_tao_id as actor,h.created_at,h.noi_dung as public_note,NULL as private_note,NULL as detail");
        $tuitionDetail=\App\Support\QuyTrinhTruong::ready() ? ", 'tuition_state', JSON_EXTRACT(h.sau,'$.hoc_phi.trang_thai')" : '';
        $registrations=DB::table('lich_su_dang_ky_truong as h')->join('dang_ky_truong as d','d.id','=','h.dang_ky_truong_id')
            ->join('chuong_trinh_truong as c','c.id','=','d.chuong_trinh_truong_id')->join('truong as s','s.id','=','c.truong_id')
            ->where('d.ho_so_du_hoc_id',$file->id)->whereIn('h.su_kien',['GHI_NHAN_NOP_THU_CONG','CAP_NHAT_KET_QUA',...\App\Support\QuyTrinhTruong::EVENTS])
            ->selectRaw("'registration' as source,h.id,h.su_kien as action,s.ten_truong as label,h.nguoi_thuc_hien_id as actor,h.created_at,NULL as public_note,h.ly_do as private_note,JSON_OBJECT('before',h.trang_thai_truoc,'after',h.trang_thai_sau,'submitted',h.ngay_nop_thuc_te,'result',h.ngay_ket_qua,'interview',h.ngay_phong_van{$tuitionDetail}) as detail");
        $events = $docs->unionAll($stages)->unionAll($notes)->unionAll($registrations);
        if (\App\Support\QuyTrinhHopDong::ready()) {
            $contracts = DB::table('lich_su_hop_dong as h')->join('hop_dong as c', 'c.id', '=', 'h.hop_dong_id')
                ->where('c.ho_so_du_hoc_id', $file->id)
                ->when($student, fn ($q) => $q->where('c.trang_thai', '!=', 'NHAP')->whereNotIn('h.su_kien', ['TAO_LUOT_KY', 'TAI_HP_GUI', 'TAI_HAI_BEN_KY', 'TRA_HP']))
                ->selectRaw("'contract' as source,h.id,h.su_kien as action,c.so_hop_dong as label,h.nguoi_thuc_hien_id as actor,h.created_at,h.noi_dung as public_note,NULL as private_note,NULL as detail");
            $events->unionAll($contracts);
        }
        if (\App\Support\ThanhToanHp::ready()) {
            $payments = DB::table('lich_su_thanh_toan as h')->where('h.ho_so_du_hoc_id', $file->id)
                ->when($student, fn ($q) => $q->where('h.cong_khai', true))
                ->selectRaw("'payment' as source,h.id,h.su_kien as action,'Thanh toán' as label,h.nguoi_thuc_hien_id as actor,h.created_at,h.noi_dung as public_note,NULL as private_note,NULL as detail");
            $events->unionAll($payments);
        }
        $page=DB::query()->fromSub($events,'events')->orderByDesc('created_at')->orderBy('source')->orderByDesc('id')->paginate(20);
        $users=NguoiDung::with(['nhanVien','hocSinh'])->whereIn('id',$page->getCollection()->pluck('actor'))->get()->keyBy('id');
        $items=$page->getCollection()->map(function($event)use($users,$student){
            $registration=$event->source==='registration' ? NhatKyHoSo::registration($event,$student) : null;
            $title=match($event->source){
                'contract'=>'Hợp đồng '.$event->label.' · '.$event->public_note,
                'registration'=>$registration['title'].' · '.$event->label,
                'document'=>NhatKyHoSo::document((object)['su_kien'=>$event->action,'chi_tiet_sau'=>$event->detail]).($event->action==='LUU_DANH_SACH'?'':' · '.$event->label),
                'stage'=>$event->label.' · '.match($event->action){'B02_LUU'=>'Lưu danh sách trường','B02_GUI_DUYET'=>'Gửi xét duyệt','B02_DUYET'=>'Phê duyệt lựa chọn','B02_TU_CHOI'=>'Từ chối lựa chọn','B02_GIOI_HAN'=>'Đổi giới hạn nộp (trước đây)','B02_DUNG_THEO_DUOI'=>'Ngừng đăng ký','COMPLETED'=>'Đã hoàn thành','PROCESSING'=>'Đang xử lý','NOT_APPLICABLE'=>'Không áp dụng','NEEDS_SUPPLEMENT'=>'Cần bổ sung',default=>'Chưa thực hiện'},
                default=>NhatKyHoSo::technical($event->public_note)?'Đã ghi nhận thay đổi hồ sơ':$event->public_note};
            $notes=array_filter([$event->source==='note'?null:$event->public_note,$student?null:$event->private_note],fn($s)=>$s&&!NhatKyHoSo::technical($s));
            if($registration)$notes=$registration['notes'];
            if(in_array($event->source,['contract','payment']))$notes=[];
            return ['key'=>$event->source.'-'.$event->id,'noi_dung'=>$title,'nguoi_thuc_hien'=>NhatKyHoSo::actor($users->get($event->actor)),
                'created_at'=>$event->created_at?\Carbon\CarbonImmutable::parse($event->created_at,'UTC')->toISOString():null,'ghi_chu'=>array_values(array_unique($notes))];
        });
        return response()->json(['success'=>true,'data'=>['items'=>$items,'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]]);
    }
}
