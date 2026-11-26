<?php

// Dedicated MariaDB verification. Never reads .env credentials or connects to port 33319.
// Start the isolated instance as documented, then: php tests/Support/payment-mariadb.php
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\HopDong;
use App\Support\MaThanhToanHp;
use App\Support\ThanhToanHp;
use App\Support\XuLySePay;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const PAYMENT_TEST_PORT = 54330;
// A new synthetic database per run; preserve earlier test evidence.
$worker = in_array($argv[1] ?? '', ['worker', 'issue-worker'], true);
define('PAYMENT_TEST_DB', $worker ? ($argv[3] ?? '') : 'hp_payments_test_'.date('Ymd_His').'_'.getmypid());
if (! preg_match('/^hp_payments_test_[0-9_]+$/D', PAYMENT_TEST_DB)) {
    throw new RuntimeException('Invalid isolated test database name.');
}
const PAYMENT_TEST_DIR = 'd:/do_an_du_hoc_han_quoc/audits/payments-20261029/mariadb';
function checkPaymentTest(bool $condition, string $message): void
{
    $GLOBALS['payment_test_assertions'] = ($GLOBALS['payment_test_assertions'] ?? 0) + 1;
    if (! $condition) {
        throw new RuntimeException($message);
    }
}

$pdo = new PDO('mysql:host=127.0.0.1;port='.PAYMENT_TEST_PORT, 'root', '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$identity = $pdo->query('SELECT @@port AS port, @@datadir AS dir, VERSION() AS version')->fetch(PDO::FETCH_ASSOC);
checkPaymentTest((int) $identity['port'] === PAYMENT_TEST_PORT && strtolower(rtrim(str_replace('\\', '/', $identity['dir']), '/')) === PAYMENT_TEST_DIR, 'Refusing: wrong test server identity.');
if (! $worker) {
    checkPaymentTest(! $pdo->query("SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='".PAYMENT_TEST_DB."'")->fetchColumn(), 'Test database already exists; preserve it, inspect before rerun.');
    $pdo->exec('CREATE DATABASE '.PAYMENT_TEST_DB.' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
}
$pdo = null;
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->afterBootstrapping(LoadConfiguration::class, function ($app) {
    $app['config']->set(['app.env' => 'testing', 'app.key' => 'base64:'.base64_encode(str_repeat('m', 32)),
        'database.default' => 'payments_test', 'database.connections' => ['payments_test' => [
            'driver' => 'mysql', 'host' => '127.0.0.1', 'port' => PAYMENT_TEST_PORT, 'database' => PAYMENT_TEST_DB,
            'username' => 'root', 'password' => '', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci',
            'prefix' => '', 'strict' => true, 'timezone' => '+00:00',
        ]], 'cache.default' => 'array', 'session.driver' => 'array', 'queue.default' => 'sync', 'mail.default' => 'array',
        'payments.mode' => 'simulation', 'payments.webhook_secret' => str_repeat('test-only-', 5),
        'payments.account_number' => '000000000000', 'payments.account_name' => 'HP TEST ONLY',
    ]);
});
$app->make(Kernel::class)->bootstrap();
checkPaymentTest(DB::connection()->getDatabaseName() === PAYMENT_TEST_DB && (int) DB::selectOne('SELECT @@port AS port')->port === PAYMENT_TEST_PORT, 'Unsafe application connection.');

if ($worker) {
    $payload = json_decode(base64_decode($argv[2]), true, flags: JSON_THROW_ON_ERROR);
    if ($argv[1] === 'issue-worker') {
        $issuer = new class extends MaThanhToanHp
        {
            private bool $first = true;

            public function generate(string $mode): string
            {
                if ($this->first) {
                    $this->first = false;

                    return 'HPT87654321';
                }

                return parent::generate($mode);
            }
        };
        DB::transaction(fn () => $issuer->createNotice($payload));
        echo "issuer committed\n";
        exit;
    }
    XuLySePay::receive($payload, json_encode($payload, JSON_THROW_ON_ERROR));
    echo "worker committed\n";
    exit;
}

// Minimal synthetic parent schema matching only the foreign keys and relationships used here.
Schema::create('nguoi_dung', function (Blueprint $t) {
    $t->id();
    $t->string('role');
    $t->string('trang_thai');
    $t->timestamps();
});
Schema::create('hoc_sinh', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('nguoi_dung_id');
});
Schema::create('nhan_vien', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('nguoi_dung_id');
    $t->string('trang_thai');
});
Schema::create('ho_so_du_hoc', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('hoc_sinh_id');
    $t->unsignedBigInteger('nhan_vien_id')->nullable();
    $t->string('trang_thai');
});
Schema::create('thong_bao', function (Blueprint $t) {
    $t->id();
    $t->unsignedBigInteger('nguoi_nhan_id');
    $t->unsignedBigInteger('ho_so_du_hoc_id')->nullable();
    $t->string('tieu_de');
    $t->text('noi_dung');
    $t->boolean('da_doc');
    $t->timestamps();
});
DB::table('nguoi_dung')->insert([['id' => 1, 'role' => 'ADMIN', 'trang_thai' => 'HOAT_DONG'], ['id' => 2, 'role' => 'STUDENT', 'trang_thai' => 'HOAT_DONG']]);
DB::table('hoc_sinh')->insert(['id' => 1, 'nguoi_dung_id' => 2]);
DB::table('ho_so_du_hoc')->insert(['id' => 1, 'hoc_sinh_id' => 1, 'trang_thai' => 'DANG_XU_LY']);
$before = DB::table('ho_so_du_hoc')->get()->toJson();
$migrations = ['2026_10_29_000001_create_contract_workflow.php', '2026_10_29_000002_create_sepay_payments.php'];
foreach ($migrations as $name) {
    (require database_path('migrations/'.$name))->up();
}
// Empty rollback and re-apply exercise FK ordering without deleting any existing data.
foreach (array_reverse($migrations) as $name) {
    (require database_path('migrations/'.$name))->down();
}
foreach ($migrations as $name) {
    (require database_path('migrations/'.$name))->up();
}
checkPaymentTest(DB::table('ho_so_du_hoc')->get()->toJson() === $before, 'Parent data changed by migration.');
$c = HopDong::create(['ho_so_du_hoc_id' => 1, 'luot_ky' => 1, 'so_hop_dong' => 'SYNTHETIC-ONLY', 'tong_usd' => '4500',
    'trang_thai' => 'HOAN_TAT', 'phien_ban' => 1, 'nguoi_tao_id' => 1, 'nguoi_xac_nhan_id' => 1, 'hoan_tat_luc' => now()->subHour()]);
$notice = ['hop_dong_id' => $c->id, 'dot' => 1, 'lan' => 1, 'moi_truong' => 'simulation', 'ma_thanh_toan' => 'HPT1234567890ABCDEF1234',
    'usd' => '1000', 'ty_gia' => '26000.125', 'vnd' => '26000125', 'nguon_ty_gia' => 'SYNTHETIC fixture', 'chot_luc' => now(),
    'ngan_hang_nhan' => 'MBBank', 'tai_khoan_nhan' => '000000000000', 'ten_nguoi_nhan' => 'HP TEST ONLY',
    'trang_thai' => 'CHO_THANH_TOAN', 'can_cu' => '{}', 'nguoi_gui_id' => 1, 'gui_luc' => now()->subMinute()];
$id = DB::table('thong_bao_thanh_toan')->insertGetId($notice);
$rounding = '2026_10_29_000003_round_hp_payments_to_vnd.php';
(require database_path('migrations/'.$rounding))->up();
checkPaymentTest((string) DB::table('thong_bao_thanh_toan')->find($id)->vnd === '26000125', 'Upgrade changed an existing locked notice.');
// Reversible before fractional amounts are stored.
(require database_path('migrations/'.$rounding))->down();
(require database_path('migrations/'.$rounding))->up();
$migrations[] = $rounding;
foreach (['26000.000499' => '26000000', '26000.000500' => '26000001', '26000.000501' => '26000001'] as $rate => $expected) {
    DB::table('thong_bao_thanh_toan')->insert([...$notice, 'dot' => 2, 'lan' => (int) substr($rate, -3),
        'ma_thanh_toan' => 'HPT'.strtoupper(bin2hex(random_bytes(10))), 'ty_gia' => $rate, 'vnd' => ThanhToanHp::money('1000', $rate)]);
    checkPaymentTest((string) DB::table('thong_bao_thanh_toan')->where('ty_gia', $rate)->value('vnd') === $expected, 'SQL/PHP rounding mismatch.');
}
$roundingRollbackBlocked = false;
try {
    (require database_path('migrations/'.$rounding))->down();
} catch (RuntimeException) {
    $roundingRollbackBlocked = true;
}
checkPaymentTest($roundingRollbackBlocked, 'Rounding rollback must preserve fractional notices.');
$badCheck = false;
try {
    DB::table('thong_bao_thanh_toan')->insert([...$notice, 'lan' => 2, 'ma_thanh_toan' => 'HPTAAAAAAAAAAAAAAAAAAAA', 'vnd' => '1']);
} catch (QueryException) {
    $badCheck = true;
}
checkPaymentTest($badCheck, 'MariaDB CHECK did not reject an inconsistent amount.');
$p = ['id' => 987654321, 'gateway' => 'MBBank', 'accountNumber' => '000000000000', 'subAccount' => '',
    'code' => $notice['ma_thanh_toan'], 'content' => $notice['ma_thanh_toan'], 'transferType' => 'in', 'transferAmount' => 26000125,
    'transactionDate' => now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'), 'referenceCode' => 'SIM-CONCURRENT', 'status_present' => false];
$children = [];
for ($i = 0; $i < 2; $i++) {
    $proc = proc_open([PHP_BINARY, __FILE__, 'worker', base64_encode(json_encode($p, JSON_THROW_ON_ERROR)), PAYMENT_TEST_DB],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, dirname(__DIR__, 2), null, ['bypass_shell' => true, 'create_no_window' => true]);
    checkPaymentTest(is_resource($proc), 'Cannot start concurrent worker.');
    fclose($pipes[0]);
    $children[] = [$proc, $pipes];
}
foreach ($children as [$proc, $pipes]) {
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    checkPaymentTest(proc_close($proc) === 0, 'Concurrent worker failed: '.$err.$out);
}
checkPaymentTest(DB::table('thu_hop_dong')->count() === 1 && DB::table('giao_dich_sepay')->count() === 1, 'Duplicate receipt under concurrent delivery.');
checkPaymentTest(ThanhToanHp::paid($c->id) === '1000', 'Incorrect debt calculation.');
checkPaymentTest((string) DB::table('thu_hop_dong')->value('vnd') === '26000125', 'Incorrect DECIMAL amount.');
$blockedRollback = false;
try {
    (require database_path('migrations/'.$migrations[1]))->down();
} catch (RuntimeException) {
    $blockedRollback = true;
}
checkPaymentTest($blockedRollback && DB::table('thu_hop_dong')->count() === 1, 'Rollback did not preserve money records.');
$codeScenarios = require __DIR__.'/payment-code-scenarios.php';
echo json_encode(['database' => PAYMENT_TEST_DB, 'port' => PAYMENT_TEST_PORT, 'version' => $identity['version'],
    'migrations' => $migrations, 'empty_rollback_reapply' => 'PASS', 'check_constraint' => 'PASS', 'concurrent_webhooks' => 'PASS',
    'decimal_half_up' => 'PASS', 'upgrade_preserves_notice' => 'PASS', 'rounding_rollback_blocked' => $roundingRollbackBlocked,
    'receipt_count' => 1, 'usd' => '1000', 'vnd' => '26000125', 'parent_data_preserved' => true,
    'nonempty_rollback_blocked' => true, 'production_connected' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
echo json_encode(['payment_code_scenarios' => $codeScenarios, 'assertions' => $GLOBALS['payment_test_assertions']], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE).PHP_EOL;
