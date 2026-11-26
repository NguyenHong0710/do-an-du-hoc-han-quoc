<?php

// Opt-in deployment smoke check: real Laravel routes + app credentials, SELECT only.
if (PHP_SAPI !== 'cli' || getenv('HP_VERIFY_MAIN_READONLY') !== '1') {
    exit(1);
}
require dirname(__DIR__, 2).'/vendor/autoload.php';

use App\Models\HoSoDuHoc;
use App\Models\NguoiDung;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Bootstrap\LoadConfiguration;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->afterBootstrapping(LoadConfiguration::class, function ($app) {
    // Ephemeral JWT cache prevents creating/revoking real user sessions.
    $app['config']->set(['jwt.cache_store' => 'array', 'cache.default' => 'array', 'logging.default' => 'null', 'app.debug' => false]);
});
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$identity = DB::selectOne('SELECT DATABASE() db, @@port port, CURRENT_USER() principal');
if ($identity->db !== 'du_hoc_han_quoc' || (int) $identity->port !== 33319 || ! str_starts_with($identity->principal, 'laravel_app@')
    || config('payments.mode') !== 'disabled' || config('payments.live_approved') !== false) {
    throw new RuntimeException('Read-only deployment check requires the expected app connection and disabled payments.');
}
DB::statement('SET SESSION TRANSACTION READ ONLY');
$file = HoSoDuHoc::where('trang_thai', 'DANG_XU_LY')
    ->whereHas('hocSinh.nguoiDung', fn ($q) => $q->where('role', 'STUDENT')->where('trang_thai', 'HOAT_DONG'))
    ->whereHas('nhanVien', fn ($q) => $q->where('trang_thai', 'DANG_LAM')->whereHas('nguoiDung', fn ($u) => $u->where('role', 'STAFF')->where('trang_thai', 'HOAT_DONG')))
    ->orderBy('id')->firstOrFail();
$users = ['ADMIN' => NguoiDung::where('role', 'ADMIN')->where('trang_thai', 'HOAT_DONG')->firstOrFail(),
    'STAFF' => $file->nhanVien->nguoiDung, 'STUDENT' => $file->hocSinh->nguoiDung];
$before = [];
foreach (['thong_bao_thanh_toan', 'giao_dich_sepay', 'thu_hop_dong', 'lich_su_thanh_toan'] as $table) {
    $before[$table] = DB::table($table)->count();
}
echo json_encode(['database' => $identity->db, 'port' => $identity->port, 'principal' => $identity->principal, 'mode' => config('payments.mode'),
    'live_approved' => config('payments.live_approved'), 'app_env' => app()->environment(), 'dossier' => $file->id, 'counts' => $before,
    'migrations' => DB::table('migrations')->whereIn('migration', ['2026_10_29_000002_create_sepay_payments', '2026_10_29_000003_round_hp_payments_to_vnd'])->get(['migration', 'batch']),
    'rounding_check' => DB::selectOne("SELECT CHECK_CLAUSE clause FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE() AND CONSTRAINT_NAME='chk_hp_payment_amount'")->clause,
    'payment_notification_fk' => DB::selectOne("SELECT REFERENCED_TABLE_NAME target FROM information_schema.KEY_COLUMN_USAGE WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='thong_bao' AND COLUMN_NAME='lich_su_thanh_toan_id' AND REFERENCED_TABLE_NAME IS NOT NULL")->target,
], JSON_THROW_ON_ERROR).PHP_EOL;
$kernel = $app->make(Kernel::class);
$base = '/api/ho-so-du-hoc/'.$file->id.'/thanh-toan';
while (($line = fgets(STDIN)) !== false) {
    $input = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
    if (($input['method'] ?? '') !== 'GET' || ! in_array($input['url'], [$base, $base.'/doi-soat', $base.'/1/checkout'], true) || ! isset($users[$input['role']])) {
        echo json_encode(['status' => 405, 'body' => '{"message":"Read-only probe"}']).PHP_EOL;

        continue;
    }
    $app['auth']->forgetGuards();
    $app['tymon.jwt']->unsetToken();
    $token = app('tymon.jwt')->fromUser($users[$input['role']]);
    $request = Request::create($input['url'], 'GET', server: ['HTTP_ACCEPT' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$token, 'REMOTE_ADDR' => '127.0.0.1']);
    $response = $kernel->handle($request);
    $kernel->terminate($request, $response);
    foreach ($before as $table => $count) {
        if (DB::table($table)->count() !== $count) {
            throw new RuntimeException('Unexpected concurrent payment write; stop verification.');
        }
    }
    echo json_encode(['status' => $response->getStatusCode(), 'body' => $response->getContent()], JSON_THROW_ON_ERROR).PHP_EOL;
}
