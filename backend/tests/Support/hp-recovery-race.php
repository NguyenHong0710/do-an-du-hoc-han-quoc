<?php
// New targeted race only: fixed sandbox port/datadir, synthetic schema, no provider API.
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Database\Connectors\ConnectionFactory;
use App\Support\XuLySePay;
function checkRecoveryRace(bool $ok):void {if(!$ok)throw new RuntimeException('Synthetic recovery race guard failed');}
checkRecoveryRace(PHP_SAPI==='cli');
$root=str_replace('\\','/',realpath(dirname(__DIR__,3)));
$work=$root.'/audits/hp-recovery-20261103';
if(!is_dir($work))mkdir($work,0777,true);
$action=$argv[1]??'parent';$db=$argv[2]??('hp_recovery_race_'.date('Ymd_His').'_'.getmypid());
checkRecoveryRace((bool)preg_match('/^hp_recovery_race_[0-9_]+$/D',$db));
$pdo=new PDO('mysql:host=127.0.0.1;port=54330','root','',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>3]);
$identity=$pdo->query('SELECT @@port p,@@datadir d')->fetch(PDO::FETCH_ASSOC);
checkRecoveryRace((int)$identity['p']===54330&&strtolower(rtrim(str_replace('\\','/',$identity['d']),'/'))===strtolower($root.'/audits/payments-20261029/mariadb'));
if($action==='parent')$pdo->exec('CREATE DATABASE '.$db.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo=null;
$app=require $root.'/backend/bootstrap/app.php';
$app->useEnvironmentPath($work)->loadEnvironmentFrom('synthetic-only-no-env');
$app->useStoragePath($work.'/storage');
foreach(['APP_CONFIG_CACHE','APP_ROUTES_CACHE','APP_EVENTS_CACHE'] as $k){putenv($k.'='.$work.'/never-'.$k.'.php');}
$conn=['driver'=>'mysql','host'=>'127.0.0.1','port'=>54330,'database'=>$db,'username'=>'root','password'=>'','charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'','strict'=>true];
$app->extend('db.factory',fn($old,$app)=>new class($app,$conn) extends ConnectionFactory {
    public function __construct($app,private array $safe){parent::__construct($app);}
    public function make(array $config,$name=null){
        foreach(['driver','host','port','database','username','password'] as $k)checkRecoveryRace((string)($config[$k]??'')===(string)$this->safe[$k]);
        foreach(['url','read','write','unix_socket','options'] as $k)checkRecoveryRace(empty($config[$k]));
        return parent::make($this->safe,$name);
    }
});
$app->afterBootstrapping(LoadConfiguration::class,function($app)use($conn){
    $app['config']->set(['app.env'=>'testing','app.key'=>'base64:'.base64_encode(str_repeat('r',32)),
        'database.default'=>'race','database.connections'=>['race'=>$conn],'logging.default'=>'null','cache.default'=>'array','session.driver'=>'array',
        'jwt.cache_store'=>'array','jwt.secret'=>str_repeat('x',64),'payments.mode'=>'simulation','payments.gateway'=>'MBBank','payments.account_number'=>'000000000000']);
    $app->detectEnvironment(fn()=>'testing');
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if($action==='parent'){
    Schema::create('nguoi_dung',function(Blueprint $t){$t->id();$t->string('role');});
    Schema::create('thong_bao_thanh_toan',function(Blueprint $t){$t->id();$t->string('ma_thanh_toan');});
    Schema::create('giao_dich_sepay',function(Blueprint $t){
        $t->id();foreach(['moi_truong','provider_id','gateway','tai_khoan','ma_thanh_toan','chieu','trang_thai','ly_do'] as $s)$t->string($s)->nullable();
        $t->string('bank_reference');$t->string('bank_key')->nullable()->unique();$t->string('fingerprint');
        $t->unsignedBigInteger('thong_bao_thanh_toan_id')->nullable();$t->decimal('vnd',20,0);$t->dateTime('giao_dich_luc');$t->dateTime('nhan_luc');$t->text('payload_ma_hoa');
        $t->unique(['moi_truong','provider_id']);
    });
    Schema::create('lich_su_thanh_toan',function(Blueprint $t){
        $t->id();foreach(['ho_so_du_hoc_id','thong_bao_thanh_toan_id','giao_dich_sepay_id','nguoi_thuc_hien_id'] as $s)$t->unsignedBigInteger($s)->nullable();
        $t->string('su_kien');$t->text('noi_dung');$t->text('chi_tiet');$t->boolean('cong_khai');$t->dateTime('created_at');
    });
    $children=[];$time=(string)(microtime(true)+2);
    foreach(['webhook','api'] as $kind){
        $proc=proc_open([PHP_BINARY,__FILE__,$kind,$db,$time],[1=>['pipe','w'],2=>['pipe','w']],$pipes,$root,null,['create_no_window'=>true]);
        checkRecoveryRace(is_resource($proc));$children[]=[$proc,$pipes];
    }
    foreach($children as [$proc,$pipes]){
        $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
        if(proc_close($proc)!==0){fwrite(STDERR,$err);throw new RuntimeException('Synthetic worker failed');}
    }
    checkRecoveryRace(DB::table('giao_dich_sepay')->count()===1&&DB::table('lich_su_thanh_toan')->count()===1);
    $result=['new_mariadb_cross_source_race'=>'PASS','ledger_rows'=>1,'event_rows'=>1,'main_database_accessed'=>false,'provider_requests'=>0,'database'=>$db];
    file_put_contents($work.'/race-result.json',json_encode($result,JSON_PRETTY_PRINT));echo json_encode($result),PHP_EOL;
}else{
    while(microtime(true)<(float)$argv[3])usleep(10000);
    $data=['id'=>$action==='api'?'api:b1111111-1111-4111-8111-111111111111':'987654321','gateway'=>'MBBank','accountNumber'=>'000000000000',
        'code'=>'HPT87654321','content'=>'Thanh toan HPT87654321','transferType'=>'in','transferAmount'=>'26000000',
        'transactionDate'=>'2026-11-02 20:00:00','referenceCode'=>'SYN-RACE-REF','subAccount'=>'','status_present'=>false];
    for($attempt=0;$attempt<5;$attempt++){
        try{XuLySePay::receive($data,json_encode($data,JSON_THROW_ON_ERROR));break;}
        catch(Illuminate\Database\QueryException $e){if($attempt===4)throw $e;usleep(200000);}
    }
    echo "PASS\n";
}
