<?php
namespace App\Http\Controllers;

use App\Support\Buoc02;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class Buoc02Controller extends Controller
{
    public function history(Request $request, string $hoSo)
    {
        $request->validate(['page'=>['sometimes','integer','min:1']]);
        Buoc02::requireReady();
        $file = \App\Support\QuyenDangKyTruong::hoSo($request->user())->findOrFail($hoSo);
        $stage = Buoc02::stage($file);
        abort_unless($stage,404);
        $page = $stage->lichSu()->with(['nguoiCapNhat.nhanVien','nguoiCapNhat.hocSinh'])->where('su_kien','like','B02_%')->orderByDesc('phien_ban')->paginate(10);
        $student = $request->user()->role === 'STUDENT';
        $public = function ($snapshot) {
            return [...(array_key_exists('gioi_han',$snapshot ?? []) ? ['gioi_han'=>$snapshot['gioi_han']] : []), 'items'=>array_map(fn($r)=>array_intersect_key($r,array_flip(['id','chuong_trinh_truong_id','thu_tu_uu_tien','trang_thai_phe_duyet','phan_hoi_phe_duyet','xet_duyet_luc','ket_thuc_theo_duoi_luc'])),$snapshot['items'] ?? [])];
        };
        return response()->json(['success'=>true,'data'=>['items'=>$page->getCollection()->map(fn($e)=>[
            'id'=>$e->id,'su_kien'=>$e->su_kien,'phien_ban'=>$e->phien_ban,'created_at'=>$e->created_at?->toISOString(),
            'truoc'=>$public($e->chi_tiet_truoc),'sau'=>$public($e->chi_tiet_sau),
            'nguoi_thuc_hien'=>$student ? match($e->nguoiCapNhat?->role) {'STUDENT'=>'Học viên',default=>'HP'} : \App\Support\NhatKyHoSo::actor($e->nguoiCapNhat),
            ...(!$student?['ly_do'=>$e->ly_do_thay_doi,'nguoi_thuc_hien_id'=>$e->nguoi_cap_nhat_id]:[]),
        ]),'pagination'=>['current_page'=>$page->currentPage(),'last_page'=>$page->lastPage(),'total'=>$page->total()]]]);
    }

    public function show(Request $request, string $hoSo)
    {
        return response()->json(['success'=>true,'data'=>Buoc02::read($request->user(),$hoSo)]);
    }

    public function update(Request $request, string $hoSo)
    {
        $action = $request->input('thao_tac');
        $rules = ['phien_ban'=>['required','integer','min:0'],'thao_tac'=>['required',Rule::in(['LUU','GUI_DUYET','DUYET','TU_CHOI','DUNG_THEO_DUOI'])],'ly_do'=>['nullable','string','max:4000']];
        if ($action === 'LUU') $rules += ['chuong_trinh_ids'=>['present','array'],'chuong_trinh_ids.*'=>['required','integer','min:1','distinct']];
        if (in_array($action,['DUYET','TU_CHOI','DUNG_THEO_DUOI'],true)) $rules['dang_ky_id']=['required','integer','min:1'];
        if (in_array($action,['DUYET','TU_CHOI'],true)) $rules['phan_hoi']=['nullable','string','max:4000'];
        foreach (array_diff(array_keys($request->all()),array_keys($rules)) as $key) $rules[$key]=['missing'];
        Buoc02::act($request->user(),$hoSo,$request->validate($rules));
        return response()->json(['success'=>true,'message'=>'Đã lưu và ghi nhận lịch sử Bước 02.','data'=>Buoc02::read($request->user(),$hoSo)]);
    }
}
