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
const REPORT_DIR = ROOT_DIR.'/audits/hp-offline-20261102';
const SAFE_DATADIR = 'd:/do_an_du_hoc_han_quoc/audits/payments-20261029/mariadb';
function verify(bool $ok, string $label): void { if (!$ok) throw new RuntimeException($label); $GLOBALS['assertions'] = ($GLOBALS['assertions'] ?? 0) + 1; }
verify(PHP_SAPI === 'cli' && strtolower(str_replace('\\','/',realpath(PHP_BINARY))) === strtolower(str_replace('\\','/',realpath(ROOT_DIR.'/audits/sepay-http-20261029/runtime/php/php.exe'))), 'Restricted PHP executable required');
$proof = json_decode(file_get_contents(REPORT_DIR.'/network-proof.json'), true, flags: JSON_THROW_ON_ERROR);
verify($proof['verified'] === true && time() - strtotime($proof['checked_utc']) < 3600, 'Fresh WFP proof required');
$worker = ($argv[1] ?? '') === 'worker';
$resume = ($argv[1] ?? '') === '--resume';
$db = ($worker || $resume) ? ($argv[2] ?? '') : 'hp_offline_test_'.date('Ymd_His').'_'.getmypid();
verify((bool) preg_match('/^hp_offline_test_[0-9_]+$/D', $db), 'Synthetic database prefix required');
$pdo = new PDO('mysql:host=127.0.0.1;port=54330', 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 3]);
$identity = $pdo->query('SELECT @@port port, @@datadir dir, VERSION() version')->fetch(PDO::FETCH_ASSOC);
verify((int)$identity['port'] === 54330 && strtolower(rtrim(str_replace('\\','/',$identity['dir']),'/')) === SAFE_DATADIR, 'Wrong sandbox instance');
if (!$worker && !$resume) $pdo->exec('CREATE DATABASE `'.$db.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
$pdo = null;
foreach (['APP_CONFIG_CACHE'=>'config.php','APP_ROUTES_CACHE'=>'routes.php','APP_EVENTS_CACHE'=>'events.php'] as $key=>$file) {
    $value = '../audits/hp-offline-20261102/unused-'.$file;
    putenv($key.'='.$value); $_ENV[$key] = $_SERVER[$key] = $value;
}
$app = require dirname(__DIR__,2).'/bootstrap/app.php';
$app->useEnvironmentPath(realpath(REPORT_DIR))->loadEnvironmentFrom('no-production-env');
$app->useStoragePath(REPORT_DIR.'/safe-storage');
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
try { require __DIR__.'/hp-ledger-scenarios.php'; } catch (Throwable $e) { fwrite(STDERR, get_class($e).': '.$e->getMessage().PHP_EOL); exit(1); }