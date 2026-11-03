<?php
namespace App\Http\Controllers;
use App\Support\NghiemThuSePay;
use App\Support\ThanhToanHp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class NghiemThuSePayController extends Controller
{
    private function admin(Request $r): void { abort_unless($r->user()?->role==='ADMIN',403); }
    private function ready(): bool { return config('payments.acceptance_enabled',false)===true && Schema::hasTable('sepay_nghiem_thu'); }
    public function index(Request $r) {
        $this->admin($r);
        if(!$this->ready()) return response()->json(['data'=>['enabled'=>false,'items'=>[]]]);
        $rows=DB::table('sepay_nghiem_thu')->where('moi_truong',config('payments.mode'))->latest('id')->limit(20)->get();
        return response()->json(['data'=>['enabled'=>true,'mode'=>config('payments.mode'),
            'intake'=>\App\Support\PaymentIntake::status(),'items'=>$rows->map(fn($p)=>NghiemThuSePay::view($p))]]);
    }
    public function store(Request $r) {
        $this->admin($r); abort_unless($this->ready(),503); ThanhToanHp::requireEnabled();
        $r->validate(['xac_nhan_khoan_rieng'=>'required|accepted']);
        return DB::transaction(function() use($r) {
            DB::table('nguoi_dung')->where('role','ADMIN')->orderBy('id')->lockForUpdate()->first();
            $exists=DB::table('sepay_nghiem_thu')->where('moi_truong',config('payments.mode'))->exists();
            abort_if($exists,409,'Đã có khoản nghiệm thu cho môi trường này; không tự tạo lần chuyển thứ hai.');
            $id=DB::table('sepay_nghiem_thu')->insertGetId(['ma'=>'HPK'.str_pad((string)random_int(0,99999999),8,'0',STR_PAD_LEFT),
                'moi_truong'=>config('payments.mode'),'tai_khoan'=>config('payments.account_number'),'gateway'=>config('payments.gateway'),
                'vnd'=>5000,'nguoi_tao_id'=>$r->user()->id,'tao_luc'=>now('UTC'),'het_han_luc'=>now('UTC')->addHours(2)]);
            return response()->json(['data'=>NghiemThuSePay::view(DB::table('sepay_nghiem_thu')->find($id))],201);
        });
    }
    public function confirm(Request $r,string $id) {
        $this->admin($r); abort_unless($this->ready(),503);
        $d=$r->validate(['bank_reference'=>'required|string|max:120','bang_chung'=>'required|string|min:10|max:1000','da_thay_tien_mb'=>'required|accepted']);
        return DB::transaction(function() use($r,$id,$d) {
            $p=DB::table('sepay_nghiem_thu')->where('moi_truong',config('payments.mode'))->where('id',$id)->lockForUpdate()->first();
            abort_unless($p,404); $view=NghiemThuSePay::view($p,true);
            abort_unless($view['trang_thai']==='DA_NHAN_WEBHOOK',409,'Chưa có đúng một giao dịch hợp lệ hoặc đã xác minh.');
            $tx=$view['giao_dich'][0];
            abort_unless(hash_equals((string)$tx->bank_reference,trim($d['bank_reference'])),422,'Mã tham chiếu MB không khớp.');
            DB::table('sepay_nghiem_thu')->where('id',$id)->update(['giao_dich_xac_minh_id'=>$tx->id,
                'nguoi_xac_minh_id'=>$r->user()->id,'xac_minh_luc'=>now('UTC'),'bang_chung_mb'=>$d['bang_chung']]);
            return response()->json(['data'=>NghiemThuSePay::view(DB::table('sepay_nghiem_thu')->find($id))]);
        });
    }
}
