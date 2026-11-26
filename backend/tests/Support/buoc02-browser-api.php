<?php
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing')exit(1);
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Contracts\Http\Kernel;

$storage=realpath(getenv('BUOC02_TEST_STORAGE')?:'');
if(!$storage||realpath(dirname($storage))!==realpath(sys_get_temp_dir())||!str_starts_with(basename($storage),'hp-buoc02-browser-'))throw new RuntimeException('Temporary storage required');
$harness=new class('testBridge') extends \Tests\Support\Buoc02TestCase {
 public function testBridge():void{}
 public function createApplication(): \Illuminate\Foundation\Application {
  $app=parent::createApplication();$app->useStoragePath(getenv('BUOC02_TEST_STORAGE'));
  $app['config']->set('logging.channels.single.path',getenv('BUOC02_TEST_STORAGE').'/test.log');return $app;
 }
 public function boot():array{
  parent::setUp();
  if (getenv('BUOC02_TEST_SCENARIO') === 'academic') {
   if(DB::connection()->getDatabaseName()!==':memory:')throw new RuntimeException('Memory database required');
   config(['buoc03'=>require config_path('buoc03.php')]);
   DB::table('loai_giay_to')->where('id',1)->update(['ma_loai'=>'HOC_BA','ten_loai'=>'Học bạ']);
   DB::table('loai_giay_to')->insert(['id'=>2,'ma_loai'=>'BANG_TOT_NGHIEP','ten_loai'=>'Bằng tốt nghiệp']);
   $this->file->giayToHoSo()->create(['loai_giay_to_id'=>2]);
  }
  if (in_array(getenv('BUOC02_TEST_SCENARIO'), ['corrections','dated-status','supplement','compact','schedule','schedule-checklist','schedule-checklist-missing','schedule-checklist-future'], true)) {
   if(DB::connection()->getDatabaseName()!==':memory:')throw new RuntimeException('Memory database required');
   $this->travelTo(now()->startOfMinute());
   $today=now('Asia/Ho_Chi_Minh')->toImmutable();
   $windows=[
    [null,null],[$today->addDay(),$today->addDays(30)],[$today->subDays(10),$today->addDays(30)],
    [$today->subDays(10),$today->addDays(2)],[$today->subDays(30),$today->subDay()],
   ];
   foreach($windows as $index=>[$start,$end]) {
    $id=$index+1;
    $program=\App\Models\ChuongTrinhTruong::find($id);
    if(!$program){$school=\App\Models\Truong::findOrFail(1)->replicate();$school->ma_truong='TEST-'.$id;$school->ten_truong='TRƯỜNG '.$id;$school->save();$program=\App\Models\ChuongTrinhTruong::findOrFail(1)->replicate();$program->ma_chuong_trinh='TEST-'.$id;$program->truong_id=$school->id;$program->thang_nhap_hoc=$id+3;}
    $program->ngay_mo_don=$start?->toDateString();$program->han_nop_ho_so=$end?->toDateString();$program->save();
    $registration=\App\Models\DangKyTruong::forceCreate(['ho_so_du_hoc_id'=>$this->file->id,'chuong_trinh_truong_id'=>$program->id,'trang_thai'=>'CHUAN_BI',
     'thu_tu_uu_tien'=>$id,'trang_thai_phe_duyet'=>'DA_DUYET','nguoi_xet_duyet_id'=>$this->admin->id,
     'xet_duyet_luc'=>now()->subDay(),'nguoi_tao_id'=>$this->admin->id,'nguoi_cap_nhat_id'=>$this->admin->id,'created_at'=>now()->subDays(2)]);
    $registration->lichSu()->create(['su_kien'=>'TAO','trang_thai_truoc'=>null,'trang_thai_sau'=>'CHUAN_BI','nguoi_thuc_hien_id'=>$this->admin->id]);
   }
   $this->choose()->assertOk();$this->readyPaper();$this->receive()->assertOk();$this->completeStep03();
   if (in_array(getenv('BUOC02_TEST_SCENARIO'), ['dated-status','corrections'], true)) $this->travelTo(now()->addDays(4));
   if (getenv('BUOC02_TEST_SCENARIO') === 'corrections') \Tests\Support\Buoc04CorrectionSqliteSchema::apply();
   if (getenv('BUOC02_TEST_SCENARIO') === 'compact') {
    DB::table('dang_ky_truong')->where('id',4)->update(['trang_thai_phe_duyet'=>'CHO_DUYET','nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null]);
    DB::table('dang_ky_truong')->where('id',5)->update(['trang_thai_phe_duyet'=>null,'nguoi_xet_duyet_id'=>null,'xet_duyet_luc'=>null,'thu_tu_uu_tien'=>null,'trang_thai'=>'DAU','ngay_nop'=>now()->subDay(),'ngay_ket_qua'=>now(),'noi_dung_ket_qua'=>'Kết quả đậu từ hồ sơ cũ.']);
   }
   if (str_starts_with(getenv('BUOC02_TEST_SCENARIO'), 'schedule-checklist')) {
    // Change only the isolated fixture's calendar; keep its checklist and API path identical.
    if (getenv('BUOC02_TEST_SCENARIO') === 'schedule-checklist-missing') DB::table('chuong_trinh_truong')->where('id',5)->update(['ngay_mo_don'=>null,'han_nop_ho_so'=>null]);
    if (getenv('BUOC02_TEST_SCENARIO') === 'schedule-checklist-future') DB::table('chuong_trinh_truong')->where('id',5)->update(['ngay_mo_don'=>$today->addDay()->toDateString(),'han_nop_ho_so'=>$today->addDays(30)->toDateString()]);
    $documents=$this->path().'/5/giay-to';
    $docId=$this->api('POST',$documents,['ma_yeu_cau'=>'TEST','ten_yeu_cau'=>'Giấy tờ thử','yeu_cau_ban_giay'=>false,'nguon_tai_lieu'=>'CHUNG','loai_giay_to_id'=>1],$this->staff)->assertCreated()->json('data.id');
    $schoolDoc=\App\Models\YeuCauGiayToTruong::findOrFail($docId);
    foreach(['CHON_PHIEN_BAN','DUYET'] as $action)$this->api('PATCH',$documents.'/'.$docId.'/thao-tac',[
     'thao_tac'=>$action,'phien_ban_cap_nhat'=>(int)$schoolDoc->lichSu()->max('id'),'phien_ban_giay_to_id'=>$this->doc->fresh()->phien_ban_hien_tai_id,
    ],$this->staff)->assertOk();
   }
  }
  if (getenv('BUOC02_TEST_SCENARIO') === 'supplement') {
   (require database_path('migrations/2026_10_25_000001_add_document_supplement_delivery.php'))->up();
   foreach ([1,2] as $id) {
    $row=\App\Models\DangKyTruong::findOrFail($id);
    $this->api('PATCH',$this->path().'/'.$id.'/ghi-nhan',['phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),
     'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->toIso8601String(),
     'xac_nhan_ngoai_lich'=>true,'ly_do'=>'Trường đã nhận hồ sơ trong fixture kiểm thử.'],$this->staff)->assertOk();
   }
  }
  if (getenv('BUOC02_TEST_JOURNEY') === '1') {
   if(DB::connection()->getDatabaseName()!==':memory:' || getenv('BUOC02_TEST_SCENARIO')!=='corrections')throw new RuntimeException('Only correction RAM fixture may migrate');
   $row=\App\Models\DangKyTruong::findOrFail(1);
   $this->api('PATCH',$this->path().'/1/ghi-nhan',['chi_trang_thai'=>true,'phien_ban_cap_nhat'=>(int)$row->lichSu()->max('id'),'trang_thai_hien_tai'=>'CHUAN_BI','trang_thai'=>'DA_NOP','ngay_nop'=>now()->subHours(72)->toIso8601String()],$this->staff)->assertOk();
   (require database_path('migrations/2026_11_19_000001_add_school_journey.php'))->up();
  }
  return [$this->admin,$this->staff,$this->student];
 }
 public function application(){return $this->app;}
};
$users=$harness->boot();$app=$harness->application();
if(DB::connection()->getDatabaseName()!==':memory:')throw new RuntimeException('Memory database required');
$tokens=[];foreach($users as $user)$tokens[$user->role]=app('tymon.jwt')->fromUser($user);
$kernel=$app->make(Kernel::class);
echo json_encode(['database'=>'sqlite::memory:','tokens'=>$tokens,'now'=>now()->toIso8601String()]).PHP_EOL;
while(($line=fgets(STDIN))!==false){
 $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
 $app['auth']->forgetGuards();$app['tymon.jwt']->unsetToken();
 $uploads=[];$uploadPaths=[];
 foreach($input['files']??[] as $name=>$value){foreach($name==='files'?$value:[$value] as $file){$path=tempnam($storage,'upload-');file_put_contents($path,base64_decode($file['data'],true));$uploadPaths[]=$path;$upload=new \Illuminate\Http\UploadedFile($path,$file['name'],$file['type'],null,true);if($name==='files')$uploads[$name][]=$upload;else $uploads[$name]=$upload;}}
 $request=Request::create($input['url'],$input['method'],$input['fields']??[],[],$uploads,['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>$uploads?'multipart/form-data':'application/json','HTTP_AUTHORIZATION'=>$input['authorization']??'','REMOTE_ADDR'=>'127.0.0.1'],$input['body']??'');
 $response=$kernel->handle($request);$kernel->terminate($request,$response);
 foreach($uploadPaths as $path)if(is_file($path))unlink($path);
 echo json_encode(['status'=>$response->getStatusCode(),'body'=>$response->getContent()],JSON_THROW_ON_ERROR).PHP_EOL;
}
