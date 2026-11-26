<?php
// CLI only. Uses the WFP-restricted PHP runtime and a new synthetic MariaDB database per run.
require dirname(__DIR__, 2).'/vendor/autoload.php';
use App\Models\HopDong;
use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use App\Support\ThanhToanHp;
use App\Support\DoiSoatThanhToan;
use App\Support\XuLySePay;
use App\Support\XacThucSePay;
use App\Http\Controllers\ThanhToanController;
use App\Http\Controllers\HoTroThanhToanController;
use App\Http\Controllers\CongNoThanhToanController;
use Illuminate\Database\Connectors\ConnectionFactory;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;

const ROOT_DIR = __DIR__.'/../../..';
const REPORT_DIR = ROOT_DIR.'/audits/payments-prelive-20261102';
const SAFE_DATADIR = 'd:/do_an_du_hoc_han_quoc/audits/payments-20261029/mariadb';
function verify(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); $GLOBALS['assertions'] = ($GLOBALS['assertions'] ?? 0) + 1; }
verify(PHP_SAPI === 'cli' && strtolower(str_replace('\\','/',realpath(PHP_BINARY))) === strtolower(str_replace('\\','/',realpath(ROOT_DIR.'/audits/sepay-http-20261029/runtime/php/php.exe'))), 'Restricted PHP executable required');
$proof = json_decode(file_get_contents(REPORT_DIR.'/network-proof.json'), true, flags: JSON_THROW_ON_ERROR);
verify($proof['verified'] === true && time() - strtotime($proof['checked_utc']) < 3600, 'Fresh WFP proof required');
$worker = ($argv[1] ?? '') === 'worker';
$resume = ($argv[1] ?? '') === '--resume';
$db = ($worker || $resume) ? ($argv[2] ?? '') : 'hp_prelive_test_'.date('Ymd_His').'_'.getmypid();
verify((bool) preg_match('/^hp_prelive_test_[0-9_]+$/D', $db), 'Synthetic database prefix required');
$pdo = new PDO('mysql:host=127.0.0.1;port=54330', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
$identity = $pdo->query('SELECT @@port port, @@datadir dir, VERSION() version')->fetch(PDO::FETCH_ASSOC);
verify((int)$identity['port'] === 54330 && strtolower(rtrim(str_replace('\\','/',$identity['dir']),'/')) === SAFE_DATADIR, 'Wrong sandbox instance');
if (!$worker && !$resume) $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = null;
foreach (['APP_CONFIG_CACHE'=>'config.php','APP_ROUTES_CACHE'=>'routes.php','APP_EVENTS_CACHE'=>'events.php'] as $key=>$file) {
    $value = '../audits/payments-prelive-20261102/unused-'.$file;
    putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require dirname(__DIR__,2).'/bootstrap/app.php';
$app->useEnvironmentPath(realpath(REPORT_DIR))->loadEnvironmentFrom('no-production-env');
$conn = ['driver'=>'mysql','host'=>'127.0.0.1','port'=>54330,'database'=>$db,'username'=>'root','password'=>'', 'charset'=>'utf8mb4','collation'=>'utf8mb4_unicode_ci','prefix'=>'','strict'=>true,'timezone'=>'+00:00'];
$app->extend('db.factory', fn ($factory,$app) => new class($app,$conn) extends ConnectionFactory {
    public function __construct($app, private array $safe) { parent::__construct($app); }
    public function make(array $config, $name = null) {
        foreach (['driver','host','port','database','username','password'] as $key) if ((string)($config[$key]??'') !== (string)$this->safe[$key]) throw new LogicException('Rejected before PDO: '.$key);
        foreach (['url','read','write','unix_socket','options'] as $key) if (!empty($config[$key])) throw new LogicException('Rejected before PDO: '.$key);
        return parent::make($this->safe,$name);
    }
});
$app->afterBootstrapping(LoadConfiguration::class, function ($app) use ($conn) {
    $app['config']->set(['app.env'=>'testing','app.debug'=>false,'app.key'=>'base64:'.base64_encode(str_repeat('p',32)),
        'database.default'=>'prelive','database.connections'=>['prelive'=>$conn], 'cache.default'=>'array','session.driver'=>'array', 'queue.default'=>'sync','mail.default'=>'array','logging.default'=>'null',
        'payments.mode'=>'simulation','payments.live_approved'=>false,'payments.webhook_auth'=>'hmac','payments.webhook_secret'=>str_repeat('synthetic-only-',4),
        'payments.account_number'=>'000000000000','payments.account_name'=>'PRELIVE SYNTHETIC ONLY','payments.gateway'=>'MBBank']);
    // Laravel binds its environment before this callback; keep the test container consistent.
    $app->detectEnvironment(fn () => 'testing');
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
verify(DB::connection()->getDatabaseName() === $db && (int)DB::selectOne('SELECT @@port port')->port === 54330, 'Unsafe Laravel connection');
DB::statement('SET SESSION innodb_lock_wait_timeout = 15');
function req(array $data=[], int $actor=1): Request { $r=Request::create('/prelive','POST',$data); $user = NguoiDung::findOrFail($actor); $r->setUserResolver(fn()=>$user); return $r; }
function execute(array $job): int {
    try {
        $c = new ThanhToanController; $s = new HoTroThanhToanController;
        switch ($job['action']) {
            case 'receive': XuLySePay::receive($job['payload'],json_encode($job['payload'],JSON_THROW_ON_ERROR)); return 200;
            case 'support': return $s->store(req($job['data'],2),(string)$job['file'])->getStatusCode();
            case 'support-update': return $s->update(req($job['data']),(string)$job['file'],(string)$job['support'])->getStatusCode();
            case 'resolve': return $c->resolve(req($job['data']),(string)$job['file'],(string)$job['tx'])->getStatusCode();
            case 'missing': return $c->missingWebhook(req($job['data']),(string)$job['file'],(string)$job['notice'])->getStatusCode();
            case 'close': DB::transaction(function() use($job) { $f=HoSoDuHoc::whereKey($job['file'])->lockForUpdate()->firstOrFail(); $f->update(['trang_thai'=>'DA_DONG']); }); return 200;
            default: throw new RuntimeException('Unknown job');
        }
    } catch (Illuminate\Http\Exceptions\HttpResponseException $e) { return $e->getResponse()->getStatusCode(); }
    catch (Symfony\Component\HttpKernel\Exception\HttpException $e) { return $e->getStatusCode(); }
}
if ($worker) {
    $job=json_decode(base64_decode($argv[3]),true,flags:JSON_THROW_ON_ERROR);
    echo "READY\n"; flush();
    $start=microtime(true); try { $status=execute($job); } catch (Throwable $e) { fwrite(STDERR,json_encode(['worker_error'=>get_class($e),'message'=>$e->getMessage()],JSON_THROW_ON_ERROR).PHP_EOL); exit(1); }
    echo json_encode(['status'=>$status,'elapsed_ms'=>round((microtime(true)-$start)*1000)],JSON_THROW_ON_ERROR)."\n"; exit;
}
$results = $resume ? json_decode(file_get_contents(REPORT_DIR.'/progress-'.$db.'.json'),true,flags:JSON_THROW_ON_ERROR)['checks'] : [];
function passed(string $name): void {
    global $results, $db;
    $results[$name] = 'PASS';
    file_put_contents(REPORT_DIR.'/progress-'.$db.'.json', json_encode(['database'=>$db,'checks'=>$results,'assertions'=>$GLOBALS['assertions']], JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo 'PASS '.$name.PHP_EOL;
}
register_shutdown_function(function () {
    if (!($GLOBALS['prelive_complete'] ?? false) && !(($GLOBALS['worker'] ?? false))) {
        fwrite(STDERR, "Runner did not reach final report; not a PASS.\n");
        exit(1);
    }
});
if (!isset($results['connection_factory_fail_closed'])) {
foreach (['port'=>33319,'host'=>'localhost','database'=>'du_hoc_han_quoc','url'=>'mysql://unused'] as $key=>$value) {
    $blocked=false; try { $app['db.factory']->make([...$conn,$key=>$value]); } catch(LogicException) { $blocked=true; }
    verify($blocked,'Connection factory unsafe '.$key);
}
passed('connection_factory_fail_closed');
}
if (!$resume) {
Schema::create('nguoi_dung',function(Blueprint $t){$t->id();$t->string('role');$t->string('trang_thai');$t->timestamps();});
Schema::create('hoc_sinh',function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_dung_id');$t->string('ho_ten');});
Schema::create('nhan_vien',function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_dung_id');$t->string('ho_ten');$t->string('trang_thai');});
Schema::create('ho_so_du_hoc',function(Blueprint $t){$t->id();$t->unsignedBigInteger('hoc_sinh_id');$t->unsignedBigInteger('nhan_vien_id')->nullable();$t->string('ma_ho_so');$t->string('trang_thai');$t->timestamps();});
Schema::create('giai_doan_ho_so',function(Blueprint $t){$t->id();$t->string('ma_giai_doan');});
Schema::create('tien_do_ho_so',function(Blueprint $t){$t->id();$t->unsignedBigInteger('ho_so_du_hoc_id');$t->unsignedBigInteger('giai_doan_ho_so_id');$t->string('trang_thai');$t->dateTime('ngay_hoan_thanh')->nullable();$t->unsignedBigInteger('nguoi_cap_nhat_id')->nullable();$t->unsignedInteger('phien_ban')->default(0);});
Schema::create('thong_bao',function(Blueprint $t){$t->id();$t->unsignedBigInteger('nguoi_nhan_id');$t->unsignedBigInteger('ho_so_du_hoc_id')->nullable();$t->string('tieu_de');$t->text('noi_dung');$t->boolean('da_doc');$t->timestamps();});
foreach(['000001_create_contract_workflow','000002_create_sepay_payments','000003_round_hp_payments_to_vnd'] as $name) (require database_path('migrations/2026_10_29_'.$name.'.php'))->up();
DB::table('nguoi_dung')->insert([['id'=>1,'role'=>'ADMIN','trang_thai'=>'HOAT_DONG'],['id'=>2,'role'=>'STUDENT','trang_thai'=>'HOAT_DONG'],['id'=>3,'role'=>'STAFF','trang_thai'=>'HOAT_DONG']]);
DB::table('hoc_sinh')->insert(['id'=>1,'nguoi_dung_id'=>2,'ho_ten'=>'Synthetic student']);
DB::table('nhan_vien')->insert(['id'=>1,'nguoi_dung_id'=>3,'ho_ten'=>'Synthetic staff','trang_thai'=>'DANG_LAM']);
DB::table('giai_doan_ho_so')->insert([['id'=>1,'ma_giai_doan'=>'NHAN_INVOICE'],['id'=>2,'ma_giai_doan'=>'NHAN_VISA']]);
}
function fixture(): array {
    $f=HoSoDuHoc::create(['hoc_sinh_id'=>1,'nhan_vien_id'=>1,'ma_ho_so'=>'SYN-'.bin2hex(random_bytes(4)),'trang_thai'=>'DANG_XU_LY']);
    $c=HopDong::create(['ho_so_du_hoc_id'=>$f->id,'luot_ky'=>1,'so_hop_dong'=>'PRELIVE-'.$f->id,'tong_usd'=>'4500','trang_thai'=>'HOAN_TAT','phien_ban'=>1,'nguoi_tao_id'=>1,'nguoi_xac_nhan_id'=>1,'hoan_tat_luc'=>now()->subHour()]);
    foreach([1,2] as $stage) DB::table('tien_do_ho_so')->insert(['ho_so_du_hoc_id'=>$f->id,'giai_doan_ho_so_id'=>$stage,'trang_thai'=>'COMPLETED','ngay_hoan_thanh'=>now()->subMinute(),'nguoi_cap_nhat_id'=>3]);
    return [$f,$c];
}
function issue(HopDong $c,int $stage=1): int {
    $ctl=new ThanhToanController;
    $data=['hop_dong_id'=>$c->id,'dot'=>$stage,'ty_gia'=>'26000.000500','nguon_ty_gia'=>'SYNTHETIC ONLY','chot_luc'=>now()->subMinute()->format('Y-m-d\TH:i:sP'),'thay_the_id'=>null];
    $quote=$ctl->quote(req($data),(string)$c->ho_so_du_hoc_id)->getData(true)['data'];
    return $ctl->send(req([...$data,'vnd_da_xem'=>$quote['vnd'],'tai_khoan_da_xem'=>$quote['tai_khoan_nhan']]),(string)$c->ho_so_du_hoc_id)->getData(true)['data']['id'];
}
function payload(int $id,array $extra=[]): array {
    static $next=null; $next ??= 910000 + 1000 * (int)DB::table('ho_so_du_hoc')->max('id'); $next++; $n=DB::table('thong_bao_thanh_toan')->find($id);
    return ['id'=>$next,'gateway'=>'MBBank','accountNumber'=>'000000000000','subAccount'=>'','code'=>$n->ma_thanh_toan,'content'=>$n->ma_thanh_toan,'transferType'=>'in','transferAmount'=>(string)$n->vnd,'transactionDate'=>now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),'referenceCode'=>'SYN-'.$next,'status_present'=>false,...$extra];
}
function race(int $file,array $jobs): array {
    global $db; $children=[]; DB::beginTransaction(); HoSoDuHoc::whereKey($file)->lockForUpdate()->firstOrFail();
    try {
        foreach($jobs as $job) {
            $proc=proc_open([PHP_BINARY,'-c',dirname(__DIR__,2).'/sandbox/sepay/php.ini',__FILE__,'worker',$db,base64_encode(json_encode($job,JSON_THROW_ON_ERROR))],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,dirname(__DIR__,2),null,['bypass_shell'=>true,'create_no_window'=>true]);
            verify(is_resource($proc),'Worker spawn'); fclose($pipes[0]);
            verify(trim(fgets($pipes[1]))==='READY','Worker readiness'); $children[]=[$proc,$pipes];
        }
        usleep(150000); // Hold the dossier lock until both independent workers are ready.
    } finally { DB::commit(); }
    $statuses=[];
    foreach($children as [$proc,$pipes]) { $out=stream_get_contents($pipes[1]);$err=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);verify(proc_close($proc)===0,'Worker failure: '.$err.$out);file_put_contents(REPORT_DIR.'/worker-output-'.$db.'.jsonl',json_encode(['out'=>$out,'err'=>$err],JSON_THROW_ON_ERROR).PHP_EOL,FILE_APPEND); $r=json_decode(trim($out),true,flags:JSON_THROW_ON_ERROR);$statuses[]=$r['status']; }
    sort($statuses); file_put_contents(REPORT_DIR.'/races-'.$db.'.jsonl',json_encode(['actions'=>array_column($jobs,'action'),'statuses'=>$statuses],JSON_THROW_ON_ERROR).PHP_EOL,FILE_APPEND); return $statuses;
}
function resolution(int $notice,int $tx,string $action,array $extra=[]): array {
    return ['thao_tac'=>$action,'thong_bao_id'=>$notice,'phien_ban'=>(int)DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id',$tx)->max('id'),'noi_dung'=>'Synthetic verified evidence','bang_chung'=>'Synthetic bank reference proof','xac_nhan'=>true,...$extra];
}
function receiptCount(HopDong $c): int {return DB::table('thu_hop_dong')->where('hop_dong_id',$c->id)->count();}
if (!isset($results['three_stages_decimal_and_duplicate_concurrency'])) {
[$f,$c]=fixture(); $n=issue($c); $p=payload($n); $job=['action'=>'receive','payload'=>$p];
verify(race($f->id,[$job,$job])===[200,200],'Concurrent duplicate responses');
verify(receiptCount($c)===1 && DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->count()===1,'Concurrent duplicate credited twice');
for($stage=2;$stage<=3;$stage++){ $next=issue($c,$stage);execute(['action'=>'receive','payload'=>payload($next)]); }
verify(ThanhToanHp::paid($c->id)==='4500' && receiptCount($c)===3,'Three-stage debt');
verify((string)DB::table('thong_bao_thanh_toan')->find($n)->vnd==='26000001','Half-up SQL amount');
passed('three_stages_decimal_and_duplicate_concurrency');
}
if (!isset($results['migration_checks_and_nonempty_rollback_guard'])) {
$c = HopDong::whereIn('id', DB::table('thu_hop_dong')->select('hop_dong_id')->groupBy('hop_dong_id')->havingRaw('count(*) = 3'))->firstOrFail(); $n = DB::table('thong_bao_thanh_toan')->where('hop_dong_id',$c->id)->where('dot',1)->value('id');
$bad=false;try {DB::table('thong_bao_thanh_toan')->where('id',$n)->update(['vnd'=>1]);}catch(Illuminate\Database\QueryException){$bad=true;}verify($bad,'Amount CHECK missing');
$blocked=false;try{(require database_path('migrations/2026_10_29_000002_create_sepay_payments.php'))->down();}catch(RuntimeException){$blocked=true;}verify($blocked && receiptCount($c)===3,'Rollback must preserve receipts');
passed('migration_checks_and_nonempty_rollback_guard');
}
if (!isset($results['support_create_and_stale_update_concurrency'])) {
[$f,$c]=fixture();$n=issue($c);$input=['thong_bao_id'=>$n,'tham_chieu'=>'SYN-SUPPORT','noi_dung'=>'Synthetic support request'];$job=['action'=>'support','file'=>$f->id,'data'=>$input];
verify(race($f->id,[$job,$job])===[201,409],'Concurrent support duplicate');
$row=(new HoTroThanhToanController)->index(req([],2),(string)$f->id)->getData(true)['data']['data'][0];
$job=['action'=>'support-update','file'=>$f->id,'support'=>$row['id'],'data'=>['phien_ban'=>$row['phien_ban'],'trang_thai'=>'DA_GIAI_QUYET','noi_dung'=>'Synthetic completed support']];
verify(race($f->id,[$job,$job])===[200,409],'Concurrent stale support updates');
verify(receiptCount($c)===0,'Support credited money');
passed('support_create_and_stale_update_concurrency');
}
if (!isset($results['refund_once_no_credit'])) {
[$f,$c]=fixture();$n=issue($c);$p=payload($n,['transferAmount'=>'100']);execute(['action'=>'receive','payload'=>$p]);$tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->value('id');
$job=['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'HOAN_TOAN_BO',['vnd_hoan'=>'100','ma_hoan_tien'=>'REFUND-SYN-ONE'])];
verify(race($f->id,[$job,$job])===[200,409],'Concurrent refund duplicate');
verify(DB::table('lich_su_thanh_toan')->where('giao_dich_sepay_id',$tx)->where('su_kien','DOI_SOAT_HOAN_TOAN_BO')->count()===1 && receiptCount($c)===0,'Refund audit or credit invariant');
passed('refund_once_no_credit');
}
if (!isset($results['exact_reconciliation_once'])) {
[$f,$c]=fixture();$n=issue($c);$p=payload($n,['code'=>null,'content'=>'Unknown synthetic transfer']);execute(['action'=>'receive','payload'=>$p]);$tx=DB::table('giao_dich_sepay')->where('provider_id',$p['id'])->value('id');
verify(execute(['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'LIEN_KET')])===200,'Link unknown payment');
$job=['action'=>'resolve','file'=>$f->id,'tx'=>$tx,'data'=>resolution($n,$tx,'XAC_NHAN_DUNG_TIEN')];
verify(race($f->id,[$job,$job])===[200,409] && receiptCount($c)===1,'Concurrent reconciliation double credit');
passed('exact_reconciliation_once');
}
if (!isset($results['close_missing_vs_receive'])) {
[$f,$c]=fixture();$n=issue($c);$p=payload($n);
$input=['thao_tac'=>'CHO_GUI_LAI','phien_ban'=>DoiSoatThanhToan::revision($n),'bank_reference'=>$p['referenceCode'],'noi_dung'=>'Synthetic missing transaction','bang_chung'=>'Synthetic verified statement','xac_nhan'=>true];
verify(execute(['action'=>'missing','file'=>$f->id,'notice'=>$n,'data'=>$input])===200,'Open missing request');
$input['thao_tac']='DONG_YEU_CAU';$input['phien_ban']=DoiSoatThanhToan::revision($n);
$status=race($f->id,[['action'=>'missing','file'=>$f->id,'notice'=>$n,'data'=>$input],['action'=>'receive','payload'=>$p]]);
verify(in_array($status,[[200,200],[200,409]],true) && receiptCount($c)===1 && DoiSoatThanhToan::missing($n)===null,'Missing close vs receipt');
passed('close_missing_vs_receive');
}
if (!isset($results['close_dossier_vs_receive'])) {
[$f,$c]=fixture();$n=issue($c);$p=payload($n);verify(race($f->id,[['action'=>'close','file'=>$f->id],['action'=>'receive','payload'=>$p]])===[200,200],'Close vs receive statuses');
verify(receiptCount($c)<=1 && HoSoDuHoc::find($f->id)->trang_thai==='DA_DONG','Close vs receive invariant');
$p2=payload($n);execute(['action'=>'receive','payload'=>$p2]);verify(DB::table('giao_dich_sepay')->where('provider_id',$p2['id'])->value('trang_thai')==='CAN_DOI_SOAT','Closed dossier accepted a new receipt');
passed('close_dossier_vs_receive');
}
$dashboard=new CongNoThanhToanController;
if (!isset($results['mariadb_json_filters'])) {
foreach(['CON_NO','DA_THU_DU','CHO_THANH_TOAN','CAN_KIEM_TRA','CHO_WEBHOOK','CHO_LAP_THONG_BAO','HO_TRO'] as $state) verify($dashboard->index(req(['state'=>$state]))->getStatusCode()===200,'MariaDB debt JSON filter '.$state);
foreach(['CAN_DOI_SOAT','DA_GHI_NHAN','DA_HOAN','CHUA_LIEN_KET'] as $state) verify($dashboard->transactions(req(['state'=>$state]))->getStatusCode()===200,'MariaDB transaction filter '.$state);
passed('mariadb_json_filters');
}
$start=microtime(true);$queries=0;DB::listen(function()use(&$queries){$queries++;});$dashboard->index(req());$queryMs=round((microtime(true)-$start)*1000,2); $queryCount=$queries;
// Authentication checks use a synthetic secret and simulation only. No Live mode or approval switch is set.
if (!isset($results['hmac_valid_tampered_expired_future_missing'])) {
$raw='{"synthetic":true}';$stamp=(string)time();$secret=config('payments.webhook_secret');
$auth=function(string $body,string $time,string $signature) { $r=Request::create('/not-a-network-call','POST',server:['HTTP_X_SEPAY_TIMESTAMP'=>$time,'HTTP_X_SEPAY_SIGNATURE'=>$signature],content:$body);try{XacThucSePay::verify($r);return 200;}catch(Symfony\Component\HttpKernel\Exception\HttpException $e){return $e->getStatusCode();}};
$sig='sha256='.hash_hmac('sha256',$stamp.'.'.$raw,$secret);
verify($auth($raw,$stamp,$sig)===200,'HMAC canonical valid');verify($auth($raw.' ',$stamp,$sig)===401,'HMAC raw-body tamper');
foreach([-301,301] as $offset){$t=(string)(time()+$offset);verify($auth($raw,$t,'sha256='.hash_hmac('sha256',$t.'.'.$raw,$secret))===401,'HMAC stale/future');}
verify($auth($raw,$stamp,'sha256='.str_repeat('0',64))===401 && $auth($raw,'','')===401,'HMAC invalid/missing');
passed('hmac_valid_tampered_expired_future_missing');
}
verify(config('payments.mode')==='simulation' && config('payments.live_approved')===false,'Live must remain disabled');
require __DIR__.'/payment-prelive-extra.php';
$report=['database'=>$db,'port'=>54330,'server_version'=>$identity['version'],'mode'=>config('payments.mode'),'live_approved'=>false,'main_database_contacted'=>false,'sepay_network_calls'=>0,'checks'=>$results,'assertions_this_invocation'=>$GLOBALS['assertions'],'small_fixture_dashboard'=>['queries'=>$queryCount,'ms'=>$queryMs],'note'=>'Synthetic parent schema + three real payment migrations; not a production-size load test. Database preserved.'];
file_put_contents(REPORT_DIR.'/mariadb-'.$db.'.json',json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
echo json_encode($report,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR).PHP_EOL;
$GLOBALS['prelive_complete'] = true;
