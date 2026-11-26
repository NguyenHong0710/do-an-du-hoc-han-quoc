<?php
// CLI-only isolated test bridge. Uses the real HTTP kernel and in-memory SQLite.
if(PHP_SAPI!=='cli' || getenv('APP_ENV')!=='testing')exit(1);
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
$harness=new class('testBridge') extends Tests\Feature\ConsultationRequestTest {
    public function boot():void{$this->setUp();}
    public function testBridge():void{}
};
$harness->boot();$app=app();
if(DB::connection()->getDatabaseName()!==':memory:')throw new LogicException('Isolated memory database required.');
$kernel=$app->make(Kernel::class);
echo json_encode(['ready'=>true,'database'=>'sqlite::memory:']).PHP_EOL;
while(($line=fgets(STDIN))!==false){
    $input=json_decode($line,true,512,JSON_THROW_ON_ERROR);
    $app['auth']->forgetGuards();$app['tymon.jwt']->unsetToken();
    $request=Request::create($input['url'],$input['method'],[],[],[],['HTTP_ACCEPT'=>'application/json','CONTENT_TYPE'=>'application/json','HTTP_AUTHORIZATION'=>$input['authorization']??'','REMOTE_ADDR'=>'127.0.0.1'],$input['body']??'');
    $response=$kernel->handle($request);$kernel->terminate($request,$response);
    echo json_encode(['status'=>$response->getStatusCode(),'body'=>$response->getContent()],JSON_THROW_ON_ERROR).PHP_EOL;
}