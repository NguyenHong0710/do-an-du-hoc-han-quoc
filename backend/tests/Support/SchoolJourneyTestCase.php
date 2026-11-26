<?php
namespace Tests\Support;

use App\Models\DangKyTruong;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Handwritten SQLite RAM fixture; no migration command, no external request. */
abstract class SchoolJourneyTestCase extends BatchDocumentsTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedTimeline();
        $catalog=new \ReflectionClass(\Database\Seeders\GiaiDoanHoSoSeeder::class);
        foreach ([...$catalog->getConstant('GIAI_DOAN_CHINH'),...$catalog->getConstant('GIAI_DOAN_CON')] as $stage) DB::table('giai_doan_ho_so')->where('ma_giai_doan',$stage['ma_giai_doan'])->update(['ten_giai_doan'=>$stage['ten_giai_doan']]);
        Schema::table('ho_so_du_hoc', fn (Blueprint $t) => $t->integer('chuong_trinh_truong_id')->nullable());
        Schema::table('lich_su_tien_do_ho_so', function (Blueprint $t) {
            foreach (['su_kien','chi_tiet_truoc','chi_tiet_sau'] as $c) $t->text($c)->nullable();
        });
        $tables = [
            'ghi_chu_ho_so'=>['#ho_so_du_hoc_id','#nguoi_tao_id','noi_dung','#cho_hoc_sinh_xem'],
            'khu_vuc'=>['ma_khu_vuc','ten_khu_vuc','trang_thai'],
            'he_du_hoc'=>['ma_he','ten_he','trang_thai'],
            'truong'=>['ma_truong','ten_truong','ten_tieng_han','ten_tieng_anh','hinh_anh','gioi_thieu','dia_chi','#khu_vuc_id','website','trang_thai','thong_tin_ky_tuc_xa','#phan_loai_top'],
            'chuong_trinh_truong'=>['#truong_id','#he_du_hoc_id','ma_chuong_trinh','ten_chuong_trinh','trang_thai','#thang_nhap_hoc','#nam_tuyen_sinh'],
            'dang_ky_truong'=>['#ho_so_du_hoc_id','#chuong_trinh_truong_id','trang_thai','ngay_nop','ngay_phong_van','ngay_ket_qua','noi_dung_ket_qua','ngay_rut','ly_do_rut','ghi_chu','chot_giay_to_luc','#nguoi_chot_giay_to_id','#nguoi_tao_id','#nguoi_cap_nhat_id','#thu_tu_uu_tien','trang_thai_phe_duyet','#nguoi_xet_duyet_id','xet_duyet_luc','phan_hoi_phe_duyet','ket_thuc_theo_duoi_luc','quy_trinh','#phien_ban_quy_trinh'],
            'lich_su_dang_ky_truong'=>['#dang_ky_truong_id','su_kien','trang_thai_truoc','trang_thai_sau','#nguoi_thuc_hien_id','ly_do','ngay_nop_thuc_te','ngay_phong_van','ngay_ket_qua','noi_dung_ket_qua','#lan_nop_id','phan_hoi','phan_hoi_luc','noi_dung_phan_hoi','yeu_cau_bo_sung_ids','ma_yeu_cau','#phien_ban','dau_vao_sha256','truoc','sau'],
            'lich_su_chon_truong'=>['#ho_so_du_hoc_id','#dang_ky_truong_id','#chuong_trinh_truoc_id','#chuong_trinh_sau_id','su_kien','#nguoi_thuc_hien_id','ly_do'],
        ];
        foreach ($tables as $name=>$columns) Schema::create($name,function (Blueprint $t) use ($name,$columns) {
            $t->id();
            foreach ($columns as $c) str_starts_with($c,'#') ? $t->integer(substr($c,1))->nullable() : $t->text($c)->nullable();
            $t->timestamps();
            if ($name==='lich_su_dang_ky_truong') { $t->unique(['dang_ky_truong_id','ma_yeu_cau'],'journey_request_unique'); $t->unique(['dang_ky_truong_id','phien_ban'],'journey_revision_unique'); }
        });
        DB::table('khu_vuc')->insert(['id'=>1,'ma_khu_vuc'=>'SEOUL','ten_khu_vuc'=>'Seoul','trang_thai'=>'HOAT_DONG']);
        DB::table('he_du_hoc')->insert(['id'=>1,'ma_he'=>'D4','ten_he'=>'Học tiếng','trang_thai'=>'HOAT_DONG']);
        for ($i=1;$i<=3;$i++) {
            DB::table('truong')->insert(['id'=>$i,'ma_truong'=>'TEST'.$i,'ten_truong'=>'Đại học thử nghiệm '.$i,'khu_vuc_id'=>1,'trang_thai'=>'CONG_KHAI','phan_loai_top'=>$i]);
            DB::table('chuong_trinh_truong')->insert(['id'=>$i,'truong_id'=>$i,'he_du_hoc_id'=>1,'ma_chuong_trinh'=>'CT'.$i,'ten_chuong_trinh'=>'Học tiếng '.$i,'trang_thai'=>'CONG_KHAI','thang_nhap_hoc'=>3,'nam_tuyen_sinh'=>2027]);
            DangKyTruong::forceCreate(['id'=>$i,'ho_so_du_hoc_id'=>1,'chuong_trinh_truong_id'=>$i,'thu_tu_uu_tien'=>$i,'trang_thai_phe_duyet'=>'DA_DUYET','nguoi_xet_duyet_id'=>$this->staff->id,'xet_duyet_luc'=>'2026-01-01','trang_thai'=>'CHUAN_BI','phien_ban_quy_trinh'=>0]);
        }
        DB::table('tien_do_ho_so')->where('id',100)->update(['trang_thai'=>'COMPLETED','ngay_bat_dau'=>'2026-01-01','ngay_hoan_thanh'=>'2026-01-01','nguoi_cap_nhat_id'=>$this->staff->id]);
    }

    protected function callApi(string $method,string $url,array $data=[],$user=null) {
        $this->app['auth']->forgetGuards(); $this->flushHeaders();
        return $this->json($method,$url,$data,['Authorization'=>'Bearer '.app('tymon.jwt')->fromUser($user??$this->staff)]);
    }
    protected function journey(string $method,string $suffix='',array $data=[],$user=null) {
        return $this->callApi($method,'/api/ho-so-du-hoc/1/dang-ky-truong'.$suffix,$data,$user);
    }
    protected function event(int $id,string $event,array $data=[],$user=null) {
        $upload=isset($data['file']);
        return $this->journey($upload?'POST':'PATCH',"/$id/quy-trinh".($upload?'/tep':''),
            [...$this->payload($id,$event),...$data],$user);
    }
    protected function payload(int $id,string $event):array {
        return ['ma_yeu_cau'=>(string)\Illuminate\Support\Str::uuid(),'phien_ban'=>(int)DangKyTruong::findOrFail($id)->phien_ban_quy_trinh,'su_kien'=>$event,'phien_ban_lua_chon'=>(int)$this->file->lichSuChonTruong()->max('id')];
    }
    protected function submitted(int $id):void {
        DangKyTruong::findOrFail($id)->forceFill(['trang_thai'=>'DA_NOP','ngay_nop'=>'2026-02-01'])->save();
    }
    protected function invoice(int $id):void {
        $this->submitted($id);
        $this->event($id,'PHONG_VAN',['yeu_cau'=>'KHONG'])->assertOk();
        $this->event($id,'TUYEN_SINH',['trang_thai'=>'DAU','ngay'=>'2026-02-02T09:00:00+07:00'])->assertOk();
        $this->event($id,'INVOICE',['ngay'=>'2026-02-03T09:00:00+07:00'])->assertOk();
    }
    protected function choose(int $id,$user=null) {
        $this->file->refresh();
        return $this->journey('PATCH','/lua-chon-chinh-thuc',[
            'dang_ky_truong_id'=>$id,'phien_ban_lua_chon'=>(int)$this->file->lichSuChonTruong()->max('id'),
            'chuong_trinh_hien_tai_id'=>$this->file->chuong_trinh_truong_id,'ly_do'=>'Học sinh xác nhận lựa chọn.'
        ],$user);
    }
    protected function pdf(string $text='proof'): \Illuminate\Http\UploadedFile {
        return \Illuminate\Http\UploadedFile::fake()->createWithContent('chung-tu.pdf',"%PDF-1.4\n".$text);
    }
    protected function paid(int $id=1):void {
        $this->invoice($id); $this->choose($id)->assertOk();
        $this->event($id,'CHUNG_TU_HOC_PHI',['ngay'=>'2026-02-04T09:00:00+07:00','file'=>$this->pdf()],$this->student)->assertCreated();
        $proof= DangKyTruong::find($id)->quy_trinh['hoc_phi']['chung_tu_id'];
        $this->event($id,'XAC_NHAN_HOC_PHI',['ngay'=>'2026-02-05T09:00:00+07:00','chung_tu_id'=>$proof])->assertOk();
    }

    protected function completeDocuments():void {
        $previousClock = \Carbon\Carbon::getTestNow();
        \Carbon\Carbon::setTestNow('2026-01-19T09:00:00+07:00');
        DB::table('giay_to_ho_so')->whereNotIn('id',[2,4])->update(['yeu_cau_nop'=>false]);
        $this->api('POST','/tai-scan-theo-lo',$this->uploads([2,4]),$this->student)->assertCreated();
        $this->api('PATCH','/duyet-theo-lo',$this->reviews([2,4]))->assertOk();
        $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2),$this->receipt(4,1)]])->assertOk();
        $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(2),$this->revision(4)],'trang_thai'=>'COMPLETED'])->assertOk();
        foreach([116,115] as $i=>$id) {
            $day='2026-01-'.(20+$i).'T09:00:00+07:00';
            \Carbon\Carbon::setTestNow($day);
            $this->callApi('PATCH','/api/ho-so-du-hoc/1/tien-do/'.$id,['phien_ban'=>0,'trang_thai'=>'COMPLETED','ngay_bat_dau'=>$day,'ngay_hoan_thanh'=>$day,'ghi_chu'=>null,'noi_dung_cong_khai'=>null,'ly_do_khong_ap_dung'=>null,'ly_do_thay_doi'=>null])->assertOk();
        }
        $this->assertTrue(\App\Support\QuyTrinhBuoc03::review($this->file)['hoan_thanh']);
        \Carbon\Carbon::setTestNow($previousClock);
    }
}
