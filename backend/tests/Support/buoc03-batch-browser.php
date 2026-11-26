<?php
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing')exit(1);
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Contracts\Http\Kernel;
$storage=realpath(getenv('BATCH_TEST_STORAGE')?:'');
if(!$storage||realpath(dirname($storage))!==realpath(sys_get_temp_dir())||!str_starts_with(basename($storage),'hp-b03-batch-'))throw new RuntimeException('Temporary storage required');
$harness=new class('testBridge') extends \Tests\Support\BatchDocumentsTestCase {
 public function testBridge():void{}
 public function boot():array{
  parent::setUp();$this->seedTimeline();
  $names=['CCCD','Học bạ','Giấy khai sinh','Bằng tốt nghiệp','Hộ chiếu','Chứng chỉ TOPIK','Chứng minh tài chính','Nghề nghiệp bố mẹ','Thông tin lưu trú','Đơn giải trình'];
  foreach($names as $i=>$name)DB::table('loai_giay_to')->where('id',$i+1)->update(['ten_loai'=>$name]);
  if(getenv('BATCH_TEST_SCENARIO')==='ready') {
   DB::table('ban_giay_ho_so')->insert(['giay_to_ho_so_id'=>1,'loai_ban'=>'BAN_SAO_CONG_CHUNG','so_can_nop'=>4,'so_da_nhan'=>0,'ap_dung'=>true]);
   $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2,4]),$this->student)->assertCreated();
   $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2,4]))->assertOk();
   $this->api('PATCH','/1/buoc-03',['phien_ban_cap_nhat'=>$this->revision(1)['phien_ban_cap_nhat'],'thao_tac'=>'NHAN_BAN','so_ban_da_nhan'=>4,'ban_giay_hop_le'=>true,'noi_dung'=>'Đã đối chiếu 4/4 bản sao công chứng.'])->assertOk();
   $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(2,2),$this->receipt(4,1)]])->assertOk();
   $this->api('PATCH','/dich-thuat-cong-chung',['items'=>[$this->revision(2),$this->revision(4)],'trang_thai'=>'COMPLETED'])->assertOk();
  }
  if(getenv('BATCH_TEST_SCENARIO')==='mixed') {
   $this->api('POST','/tai-scan-theo-lo',$this->uploads([1,2,3,4,5]),$this->student)->assertCreated();
   $this->api('PATCH','/duyet-theo-lo',$this->reviews([1,2,4,5]))->assertOk();
   $this->api('PATCH','/nhan-ban-theo-lo',['items'=>[$this->receipt(1,1),$this->receipt(2,2),$this->receipt(5,1)]])->assertOk();
   // Pending scan must remain reviewable even when previous paper receipt is complete.
   DB::table('giay_to_ho_so')->where('id',3)->update(['so_ban_can_nop'=>1,'so_ban_da_nhan'=>1,'ban_giay_hop_le'=>true]);
  }
  return [$this->admin,$this->staff,$this->student];
 }
 public function timeline(string $role):array {
  $workflow=\App\Support\QuyTrinhBuoc03::review($this->file);
  $data=\App\Support\TinhTienDoHoSo::calculate(\App\Models\GiaiDoanHoSo::all(),$this->file->tienDoHoSo()->get(),collect(),false,$role!=='STUDENT',null,$workflow);
  foreach($data['items'] as &$parent)foreach($parent['buoc_con'] as &$node)$node['can_cap_nhat']=$role!=='STUDENT'&&in_array($node['ma_giai_doan'],\App\Support\QuyTrinhBuoc03::MANUAL,true);
  return $data;
 }
 public function application(){return $this->app;}
};
$users=$harness->boot();$app=$harness->application();
if(DB::connection()->getDatabaseName()!==':memory:')throw new RuntimeException('RAM only');
$tokens=[];foreach($users as $user)$tokens[$user->role]=app('tymon.jwt')->fromUser($user);
$kernel=$app->make(Kernel::class);
echo json_encode(['database'=>'sqlite::memory:','tokens'=>$tokens]).PHP_EOL;
while(($line=fgets(STDIN))!==false){
 $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
 if($input['method']==='GET'&&$input['url']==='/api/ho-so-du-hoc/1/tien-do') {
  $role=array_search(str_replace('Bearer ','',$input['authorization']??''),$tokens,true);if(!$role)throw new RuntimeException('Test token required');
  echo json_encode(['status'=>200,'body'=>json_encode(['data'=>$harness->timeline($role)])]).PHP_EOL;continue;
 }
 $app['auth']->forgetGuards();$app['tymon.jwt']->unsetToken();
 $uploads=[];$uploadPaths=[];
 foreach($input['files']??[] as $index=>$files)foreach($files as $file){
  $path=tempnam($storage,'upload-');file_put_contents($path,base64_decode($file['data'],true));$uploadPaths[]=$path;
  $uploads['items'][$index]['files'][]=new \Illuminate\Http\UploadedFile($path,$file['name'],$file['type'],null,true);
 }
 foreach($input['singleFiles']??[] as $file){
  $path=tempnam($storage,'upload-');file_put_contents($path,base64_decode($file['data'],true));$uploadPaths[]=$path;
  $upload=new \Illuminate\Http\UploadedFile($path,$file['name'],$file['type'],null,true);
  if(($file['field']??'files[]')==='file')$uploads['file']=$upload;else $uploads['files'][]=$upload;
 }
 $request=Request::create($input['url'],$input['method'],$input['fields']??[],[],$uploads,['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>$uploads?'multipart/form-data':'application/json','HTTP_AUTHORIZATION'=>$input['authorization']??'','REMOTE_ADDR'=>'127.0.0.1'],$input['body']??'');
 $response=$kernel->handle($request);$kernel->terminate($request,$response);
 foreach($uploadPaths as $path)if(is_file($path))unlink($path);
 if($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse){
  ob_start();$response->sendContent();$bytes=ob_get_clean();
  echo json_encode(['status'=>$response->getStatusCode(),'binary'=>true,'headers'=>$response->headers->all(),'body'=>base64_encode($bytes)],JSON_THROW_ON_ERROR).PHP_EOL;
 }else echo json_encode(['status'=>$response->getStatusCode(),'body'=>$response->getContent()],JSON_THROW_ON_ERROR).PHP_EOL;
}
