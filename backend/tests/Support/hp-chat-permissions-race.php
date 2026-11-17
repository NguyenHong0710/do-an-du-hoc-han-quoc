<?php
// Two real MariaDB connections race on synthetic chat tables, never the website instance.
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use App\Models\{NguoiDung,HpChatThread,HpChatMessage};
use App\Support\HpAi\ChatThreads;
function ensureChatRace(bool $ok,string $message):void {if(!$ok)throw new RuntimeException($message);}
$root=str_replace('\\','/',realpath(dirname(__DIR__,3)));$work=$root.'/work/hp-chat';
$worker=($argv[1]??'')==='worker';$database=$worker?($argv[2]??''):'hp_chat_race_'.date('Ymd_His').'_'.getmypid();
ensureChatRace(PHP_SAPI==='cli' && preg_match('/^hp_chat_race_[0-9_]+$/D',$database),'Invalid isolated test target');
$pdo=new PDO('mysql:host=127.0.0.1;port=54330','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3]);
$identity=$pdo->query('SELECT @@port port, @@datadir dir')->fetch(PDO::FETCH_ASSOC);
ensureChatRace((int)$identity['port']===54330&&strtolower(rtrim(str_replace('\\','/',$identity['dir']),'/'))===strtolower($root.'/audits/payments-20261029/mariadb'),'Wrong sandbox instance');
if(!$worker)$pdo->exec('CREATE DATABASE `'.$database.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$app=require $root.'/backend/bootstrap/app.php';$app->useEnvironmentPath($work)->loadEnvironmentFrom('no-live-env');
foreach(['app/private','framework/cache/data','framework/views','logs'] as $dir)if(!is_dir($work.'/race-storage/'.$dir))mkdir($work.'/race-storage/'.$dir,0777,true);
$app->useStoragePath($work.'/race-storage');
foreach(['APP_CONFIG_CACHE','APP_ROUTES_CACHE','APP_EVENTS_CACHE'] as $key)putenv($key.'='.$work.'/unused-'.$key.'.php');
$app->afterBootstrapping(LoadConfiguration::class,function($app)use($database){
    $app['config']->set(['app.env'=>'testing','app.debug'=>false,'app.key'=>'base64:'.base64_encode(str_repeat('c',32)),
        'database.default'=>'race','database.connections'=>['race'=>['driver'=>'mysql','host'=>'127.0.0.1','port'=>54330,'database'=>$database,'username'=>'root','password'=>'','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'','strict'=>true]],
        'cache.default'=>'array','hp_ai.cache_store'=>'array','logging.default'=>'null','queue.default'=>'sync','session.driver'=>'array']);
    $app->detectEnvironment(fn()=>'testing');
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
ensureChatRace(DB::connection()->getDatabaseName()===$database,'Wrong database');
if($worker){
    $actor=NguoiDung::findOrFail((int)$argv[3]);
    echo json_encode(['ready'=>true,'connection'=>(int)DB::selectOne('SELECT CONNECTION_ID() id')->id]).PHP_EOL;flush();
    try {$t=app(ChatThreads::class)->transition(1,$actor,'claim',(string)Illuminate\Support\Str::uuid());$status=200;}
    catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$status=$e->getStatusCode();}
    echo json_encode(['actor'=>$actor->id,'status'=>$status]).PHP_EOL;exit(0);
}
Schema::create('nguoi_dung',function(Blueprint $t){$t->id();$t->string('email');$t->string('role');$t->string('trang_thai');$t->timestamps();});
foreach(['hoc_sinh','nhan_vien'] as $name)Schema::create($name,function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_dung_id');$t->string('ho_ten');});
(require $root.'/backend/database/migrations/2026_11_16_000001_create_hp_chat.php')->up();
foreach([1=>'STUDENT',2=>'STAFF',3=>'STAFF'] as $id=>$role){$u=new NguoiDung;$u->forceFill(['id'=>$id,'email'=>'race'.$id.'@chat.test','role'=>$role,'trang_thai'=>'HOAT_DONG'])->save();}
HpChatThread::create(['id'=>1,'user_id'=>1,'mode'=>'WAITING']);$workers=[];
try {
    DB::beginTransaction();HpChatThread::lockForUpdate()->findOrFail(1);
    foreach([2,3] as $actor){
        $process=proc_open([PHP_BINARY,__FILE__,'worker',$database,(string)$actor],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,$root.'/backend');
        ensureChatRace(is_resource($process),'Worker failed to start');fclose($pipes[0]);stream_set_timeout($pipes[1],10);
        $ready=json_decode(fgets($pipes[1]),true);ensureChatRace(($ready['ready']??false)===true,'Worker not ready');$workers[]=['process'=>$process,'pipes'=>$pipes,'connection'=>$ready['connection']];
    }
    $connections=implode(',',array_column($workers,'connection'));$waiting=0;$deadline=microtime(true)+8;
    do {$waiting=(int)$pdo->query('SELECT COUNT(DISTINCT t.trx_mysql_thread_id) FROM information_schema.INNODB_LOCK_WAITS w JOIN information_schema.INNODB_TRX t ON t.trx_id=w.requesting_trx_id WHERE t.trx_mysql_thread_id IN ('.$connections.')')->fetchColumn();if($waiting<2)usleep(100000);}while($waiting<2&&microtime(true)<$deadline);
    ensureChatRace($waiting===2,'Both workers must be simultaneously waiting for the same locked row');
    DB::commit();$outcomes=[];
    foreach($workers as $w){$outcomes[]=json_decode(fgets($w['pipes'][1]),true);fclose($w['pipes'][1]);fclose($w['pipes'][2]);ensureChatRace(proc_close($w['process'])===0,'Worker failed');}
    $codes=array_column($outcomes,'status');sort($codes);ensureChatRace($codes===[200,409],'Exactly one claim must succeed');
    ensureChatRace(HpChatMessage::where('role','system')->count()===1,'Exactly one participation event');
    $t=HpChatThread::first();ensureChatRace($t->mode==='HUMAN','Thread must be human');
    $winner=array_values(array_filter($outcomes,fn($r)=>$r['status']===200))[0]['actor'];ensureChatRace($t->staff_id===$winner,'Winner must own thread');
    $loser=$winner===2?3:2;$denied=false;try{app(ChatThreads::class)->snapshotFor($t,NguoiDung::find($loser),true);}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){$denied=$e->getStatusCode()===403;}
    ensureChatRace($denied,'Losing staff cannot read history');
    $result=['passed'=>true,'database'=>$database,'port'=>54330,'simultaneously_blocked_connections'=>$waiting,'outcomes'=>$outcomes,'participation_events'=>1,'loser_history_denied'=>true,'live_database_accessed'=>false];
    file_put_contents($work.'/permissions-race.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result,JSON_PRETTY_PRINT).PHP_EOL;
} finally {while(DB::transactionLevel()>0)DB::rollBack();}
