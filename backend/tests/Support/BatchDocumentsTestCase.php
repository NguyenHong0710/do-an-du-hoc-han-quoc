<?php
namespace Tests\Support;

use App\Models\NguoiDung;
use App\Models\HoSoDuHoc;
use App\Models\GiayToHoSo;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Http;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/** Minimal handwritten RAM schema. Never loads or executes a migration. */
abstract class BatchDocumentsTestCase extends TestCase
{
    protected $admin, $staff, $student, $otherStudent, $otherStaff, $file;
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') throw new \LogicException('RAM only');
        Http::preventStrayRequests(); Storage::fake('ho_so_private');
        $tables = [
            'nguoi_dung' => ['email','password','role','trang_thai'],
            'nhan_vien' => ['#nguoi_dung_id','ho_ten','ma_nhan_vien','trang_thai'],
            'hoc_sinh' => ['#nguoi_dung_id','ho_ten'],
            'ho_so_du_hoc' => ['#hoc_sinh_id','#nhan_vien_id','ma_ho_so','trang_thai','chot_giay_to_luc','#nguoi_chot_giay_to_id'],
            'loai_giay_to' => ['ma_loai','ten_loai','mo_ta'],
            'giay_to_ho_so' => ['#ho_so_du_hoc_id','#loai_giay_to_id','trang_thai','duong_dan_file','ngay_nop','noi_dung_yeu_cau_bo_sung','ly_do_khong_yeu_cau',
                '#nguoi_cap_nhat_id','#phien_ban_hien_tai_id','trang_thai_ban_giay','ngay_nhan_ban_giay','#nguoi_nhan_ban_giay_id','ghi_chu',
                '#yeu_cau_nop','#so_ban_can_nop','#so_ban_da_nhan','huong_dan_nop','#ban_giay_hop_le','yeu_cau_nop_luc','yeu_cau_nop_nguon',
                'cau_hinh_ban_giay_luc','#can_dich_thuat','#can_cong_chung','#thuoc_bo_tem','dich_thuat','cong_chung','dich_thuat_nguon','cong_chung_nguon'],
            'phien_ban_giay_to' => ['#giay_to_ho_so_id','#yeu_cau_giay_to_truong_id','#so_phien_ban','disk','duong_dan_file','ten_file_goc','mime_type','#kich_thuoc','sha256','trang_thai_duyet','#nguoi_tai_len_id','#nguoi_duyet_id','duyet_luc','ly_do_tu_choi'],
            'lich_su_giay_to' => ['#giay_to_ho_so_id','#phien_ban_giay_to_id','su_kien','trang_thai_truoc','trang_thai_sau','ban_giay_truoc','ban_giay_sau','ngay_nhan_truoc','ngay_nhan_sau','noi_dung_cong_khai','ghi_chu_noi_bo','#nguoi_thuc_hien_id','chi_tiet_truoc','chi_tiet_sau'],
            'ban_giay_ho_so' => ['#giay_to_ho_so_id','loai_ban','#so_can_nop','#so_da_nhan','#ap_dung'],
            'thong_bao' => ['#nguoi_nhan_id','#ho_so_du_hoc_id','#lich_su_giay_to_id','tieu_de','noi_dung','#da_doc'],
            'giai_doan_ho_so' => ['ma_giai_doan','ten_giai_doan','#thu_tu','#giai_doan_cha_id','cach_xac_dinh'],
            'tien_do_ho_so' => ['#ho_so_du_hoc_id','#giai_doan_ho_so_id','bang_chung_buoc03','trang_thai','#phien_ban','ngay_bat_dau','ngay_hoan_thanh','noi_dung_cong_khai','ghi_chu','ly_do_khong_ap_dung','#nguoi_cap_nhat_id'],
            'lich_su_tien_do_ho_so' => ['#tien_do_ho_so_id','#ho_so_du_hoc_id','#phien_ban','#nguoi_cap_nhat_id','ly_do_thay_doi','trang_thai_truoc','trang_thai_sau','ngay_bat_dau_truoc','ngay_bat_dau_sau','ngay_hoan_thanh_truoc','ngay_hoan_thanh_sau','ghi_chu_truoc','ghi_chu_sau','noi_dung_cong_khai_truoc','noi_dung_cong_khai_sau','ly_do_khong_ap_dung_truoc','ly_do_khong_ap_dung_sau','bang_chung_buoc03_truoc','bang_chung_buoc03_sau'],
        ];
        foreach ($tables as $name => $columns) Schema::create($name, function (Blueprint $t) use ($columns, $name) {
            $t->id(); foreach ($columns as $column) {
                if (str_starts_with($column, '#')) $t->integer(substr($column, 1))->nullable(); else $t->text($column)->nullable();
            }
            $t->timestamps();
            if ($name === 'ban_giay_ho_so') $t->unique(['giay_to_ho_so_id','loai_ban']);
            if ($name === 'thong_bao') $t->unique(['nguoi_nhan_id','lich_su_giay_to_id']);
        });
        foreach (['admin'=>'ADMIN','staff'=>'STAFF','student'=>'STUDENT','otherStudent'=>'STUDENT','otherStaff'=>'STAFF'] as $field => $role) {
            $this->$field = NguoiDung::forceCreate(['email'=>$field.'@batch.test','password'=>'Test-only-123!','role'=>$role,'trang_thai'=>'HOAT_DONG']);
        }
        DB::table('nhan_vien')->insert(['id'=>1,'nguoi_dung_id'=>$this->staff->id,'ho_ten'=>'Staff fixture','trang_thai'=>'DANG_LAM']);
        DB::table('hoc_sinh')->insert(['id'=>1,'nguoi_dung_id'=>$this->student->id,'ho_ten'=>'Student fixture']);
        $this->file=HoSoDuHoc::forceCreate(['id'=>1,'hoc_sinh_id'=>1,'nhan_vien_id'=>1,'ma_ho_so'=>'BATCH-TEST','trang_thai'=>'DANG_XU_LY']);
        $codes=['CCCD','HOC_BA','GIAY_KHAI_SINH','BANG_TOT_NGHIEP','HO_CHIEU','CHUNG_CHI_TOPIK','CHUNG_MINH_TAI_CHINH','XAC_NHAN_NGHE_NGHIEP_BO_ME','XAC_NHAN_THONG_TIN_LUU_TRU','DON_GIAI_TRINH'];
        foreach ($codes as $i=>$code) {
            DB::table('loai_giay_to')->insert(['id'=>$i+1,'ma_loai'=>$code,'ten_loai'=>$code]);
            GiayToHoSo::forceCreate(['id'=>$i+1,'ho_so_du_hoc_id'=>1,'loai_giay_to_id'=>$i+1,'trang_thai'=>'NOT_SUBMITTED','yeu_cau_nop'=>true,'trang_thai_ban_giay'=>'CHUA_NHAN']);
        }
    }
    protected function seedTimeline(): void {
        foreach ([...\App\Support\KhoiTaoHoSoDuHoc::CHINH, ...\App\Support\KhoiTaoHoSoDuHoc::CON] as $i=>$code) {
            DB::table('giai_doan_ho_so')->insert(['id'=>100+$i,'ma_giai_doan'=>$code,'ten_giai_doan'=>$code,'thu_tu'=>$i<13?$i+1:$i-12,
                'giai_doan_cha_id'=>$i>=13?102:null,'cach_xac_dinh'=>$i===2?'TU_BUOC_CON':($i===13?'TU_GIAY_TO':'THU_CONG')]);
            DB::table('tien_do_ho_so')->insert(['id'=>100+$i,'ho_so_du_hoc_id'=>1,'giai_doan_ho_so_id'=>100+$i,'phien_ban'=>0,'trang_thai'=>in_array($i,[2,13])?null:'NOT_STARTED']);
        }
    }
    protected function api(string $method, string $suffix, array $data=[], $user=null) {
        $this->app['auth']->forgetGuards(); $this->flushHeaders();
        $token=app('tymon.jwt')->fromUser($user??$this->staff);
        return $this->json($method,'/api/ho-so-du-hoc/1/giay-to'.$suffix,$data,['Authorization'=>'Bearer '.$token]);
    }
    protected function revision(int $id): array { return ['id'=>$id,'phien_ban_cap_nhat'=>(int)GiayToHoSo::findOrFail($id)->lichSu()->max('id')]; }
    protected function uploads(array $ids): array {
        return ['items'=>array_map(fn($id)=>[...$this->revision($id),'files'=>[UploadedFile::fake()->createWithContent('scan.pdf',"%PDF-1.4\nTest only ".$id)]],$ids)];
    }
    protected function reviews(array $ids, string $action='DUYET'): array {
        return ['items'=>array_map(fn($id)=>[...$this->revision($id),'phien_ban_giay_to_id'=>GiayToHoSo::find($id)->phien_ban_hien_tai_id,
            'thao_tac'=>$action,'noi_dung'=>$action==='DUYET'?'File hợp lệ.':'Ảnh mờ, vui lòng chụp lại.','so_ban_can_nop'=>$id===2?2:1,'huong_dan_nop'=>'Bản gốc hoặc bản sao công chứng.'],$ids)];
    }
    protected function receipt(int $id, int $count, string $type='BAN_GOC'): array {
        return [...$this->revision($id),'ban_giay_hop_le'=>true,'ban_giay'=>[['loai_ban'=>$type,'so_da_nhan'=>$count,'so_can_nop'=>null]]];
    }
}
