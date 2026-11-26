<?php
if(PHP_SAPI!=='cli'||getenv('APP_ENV')!=='testing')exit(1);
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
use Illuminate\Contracts\Http\Kernel;
$storage=realpath(getenv('BATCH_TEST_STORAGE')?:'');
if(!$storage||realpath(dirname($storage))!==realpath(sys_get_temp_dir())||!str_starts_with(basename($storage),'hp-b03-batch-'))throw new RuntimeException('Temporary storage required');
$harness=new class('testBridge') extends \Tests\Support\SchoolJourneyTestCase {
 public function testBridge():void{}
 public function boot():array {
  parent::setUp();
  if(getenv('BATCH_TEST_SCENARIO')!=='blocked') $this->completeDocuments();
  if(getenv('BATCH_TEST_SCENARIO')==='invoice') { $this->invoice(1);$this->choose(1)->assertOk(); }
  if(getenv('BATCH_TEST_SCENARIO')==='submitted') { $this->submitted(1);$this->submitted(2); }
  return [$this->admin,$this->staff,$this->student];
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
 Request::enableHttpMethodParameterOverride();
 $request=Request::create($input['url'],$input['method'],$input['fields']??[],[],$uploads,['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>isset($input['fields'])?'multipart/form-data':'application/json','HTTP_AUTHORIZATION'=>$input['authorization']??'','REMOTE_ADDR'=>'127.0.0.1'],$input['body']??'');
 $response=$kernel->handle($request);$kernel->terminate($request,$response);
 foreach($uploadPaths as $path)if(is_file($path))unlink($path);
 if($response instanceof \Symfony\Component\HttpFoundation\StreamedResponse){
  ob_start();$response->sendContent();$bytes=ob_get_clean();
  echo json_encode(['status'=>$response->getStatusCode(),'binary'=>true,'headers'=>$response->headers->all(),'body'=>base64_encode($bytes)],JSON_THROW_ON_ERROR).PHP_EOL;
 }else echo json_encode(['status'=>$response->getStatusCode(),'body'=>$response->getContent()],JSON_THROW_ON_ERROR).PHP_EOL;
}
