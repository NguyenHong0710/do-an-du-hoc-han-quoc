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
const REPORT_DIR = ROOT_DIR.'/audits/hp-intake-20261102';
const SAFE_DATADIR = 'd:/do_an_du_hoc_han_quoc/audits/payments-20261029/mariadb';
function verify(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); $GLOBALS['assertions'] = ($GLOBALS['assertions'] ?? 0) + 1; }
verify(PHP_SAPI === 'cli' && strtolower(str_replace('\\','/',realpath(PHP_BINARY))) === strtolower(str_replace('\\','/',realpath(ROOT_DIR.'/audits/sepay-http-20261029/runtime/php/php.exe'))), 'Restricted PHP executable required');
$proof = json_decode(file_get_contents(REPORT_DIR.'/network-proof.json'), true, flags: JSON_THROW_ON_ERROR);
verify($proof['verified'] === true && time() - strtotime($proof['checked_utc']) < 3600, 'Fresh WFP proof required');
$worker = ($argv[1] ?? '') === 'worker';
$resume = ($argv[1] ?? '') === '--resume';
$db = ($worker || $resume) ? ($argv[2] ?? '') : 'hp_intake_test_'.date('Ymd_His').'_'.getmypid();
verify((bool) preg_match('/^hp_intake_test_[0-9_]+$/D', $db), 'Synthetic database prefix required');
$pdo = new PDO('mysql:host=127.0.0.1;port=54330', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
$identity = $pdo->query('SELECT @@port port, @@datadir dir, VERSION() version')->fetch(PDO::FETCH_ASSOC);
verify((int)$identity['port'] === 54330 && strtolower(rtrim(str_replace('\\','/',$identity['dir']),'/')) === SAFE_DATADIR, 'Wrong sandbox instance');
if (!$worker && !$resume) $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = null;
foreach (['APP_CONFIG_CACHE'=>'config.php','APP_ROUTES_CACHE'=>'routes.php','APP_EVENTS_CACHE'=>'events.php'] as $key=>$file) {
    $value = '../audits/hp-intake-20261102/unused-'.$file;
    putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require dirname(__DIR__,2).'/bootstrap/app.php';
$app->useEnvironmentPath(realpath(REPORT_DIR))->loadEnvironmentFrom('no-production-env');
$app->useStoragePath(REPORT_DIR.'/safe-storage-'.$db);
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
(require database_path('migrations/2026_11_02_000001_create_sepay_acceptance.php'))->up();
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

function receiptCount(HopDong $c): int {return DB::table('thu_hop_dong')->where('hop_dong_id',$c->id)->count();}
try { require __DIR__.'/hp-intake-scenarios.php'; } catch(Throwable $e) { fwrite(STDERR,get_class($e).': '.$e->getMessage().PHP_EOL.$e->getTraceAsString()); exit(1); }
