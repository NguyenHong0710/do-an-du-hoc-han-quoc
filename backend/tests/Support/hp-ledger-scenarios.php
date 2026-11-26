<?php
// Included only after hp-offline-mariadb.php has verified WFP, datadir and a synthetic DB.
use App\Support\OfflineReconciliation as Reconcile;
use App\Support\PaymentLedgerSnapshot as Ledger;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\Schema\Blueprint;

$checks = [];
function offlinePass(string $name): void { $GLOBALS['checks'][] = ['name'=>$name,'result'=>'PASS']; echo "PASS ".$name.PHP_EOL; }
Schema::create('giao_dich_sepay', function (Blueprint $t) {
    $t->id(); $t->string('provider_id'); $t->string('bank_reference')->nullable(); $t->decimal('vnd',20,0);
    $t->dateTime('giao_dich_luc'); $t->string('ma_thanh_toan')->nullable(); $t->string('chieu');
    $t->string('trang_thai'); $t->string('ly_do')->nullable(); $t->string('moi_truong');
    $t->string('gateway'); $t->string('tai_khoan'); $t->text('payload_ma_hoa');
});
Schema::create('thu_hop_dong', function (Blueprint $t) { $t->id(); $t->unsignedBigInteger('giao_dich_sepay_id')->unique(); });
$base = ['provider_id'=>'1001','bank_reference'=>'SYNTHETIC-REF-1','vnd'=>'100000','giao_dich_luc'=>'2026-11-02 01:00:00',
    'ma_thanh_toan'=>'HPT00000001','chieu'=>'in','trang_thai'=>'DA_GHI_NHAN','ly_do'=>null,
    'moi_truong'=>'simulation','gateway'=>'MBBank','tai_khoan'=>'000000000000','payload_ma_hoa'=>'SYNTHETIC-NOT-EXPORTED'];
DB::table('giao_dich_sepay')->insert($base);
DB::table('thu_hop_dong')->insert(['giao_dich_sepay_id'=>1]);
foreach ([
    ['provider_id'=>'1002','tai_khoan'=>'000000000001'],
    ['provider_id'=>'1003','moi_truong'=>'live'],
    ['provider_id'=>'1004','gateway'=>'OtherBank'],
    ['provider_id'=>'1005','giao_dich_luc'=>'2026-11-03 00:00:00'],
    ['provider_id'=>'1006','giao_dich_luc'=>'2026-11-01 23:59:59'],
] as $change) DB::table('giao_dich_sepay')->insert(array_replace($base,$change));
DB::connection()->enableQueryLog();
$snapshot=Ledger::capture(DB::connection(),'simulation','000000000000','2026-11-02T00:00:00Z','2026-11-03T00:00:00Z');
$queries=DB::getQueryLog();
verify(count($queries)===1 && str_starts_with(trim($queries[0]['query']), 'SELECT'), 'Exporter must issue one SELECT only');
verify(count($snapshot['rows'])===1 && $snapshot['rows'][0]['receipt_count']===1, 'Scope/date boundary/receipt count');
verify(!str_contains(json_encode($snapshot),'SYNTHETIC-NOT-EXPORTED'), 'Payload leaked');
offlinePass('one SELECT, scoped account/mode/bank/window, no payload export');

$out=REPORT_DIR.'/ledger-'.$db;
mkdir($out); mkdir($out.'/storage/app/private/reconciliation',0777,true);
$app->useStoragePath($out.'/storage');
DB::flushQueryLog();
verify(Artisan::call('hp:payments-ledger')===1 && DB::getQueryLog()===[], 'Missing explicit read permission must reject before query');
offlinePass('export command rejects without explicit read flag');
$options=['--authorized-read'=>true,'--mode'=>'simulation','--account'=>'000000000000',
    '--from'=>'2026-11-02T00:00:00Z','--to'=>'2026-11-03T00:00:00Z','--file'=>'snapshot.json'];
verify(Artisan::call('hp:payments-ledger',$options)===0,'Authorized sandbox export failed: '.Artisan::output());
$ledgerPath=$out.'/storage/app/private/reconciliation/snapshot.json';
verify(Reconcile::read($ledgerPath)===$snapshot,'Command output mismatch');
DB::flushQueryLog();
verify(Artisan::call('hp:payments-ledger',$options)===1 && DB::getQueryLog()===[], 'Overwrite not rejected before query');
$options['--file']='../escape.json';
verify(Artisan::call('hp:payments-ledger',$options)===1 && DB::getQueryLog()===[], 'Path traversal accepted');
offlinePass('private export, overwrite and path traversal rejected');

$statement=$snapshot; $statement['kind']='statement';
foreach($statement['rows'] as &$row) { unset($row['status'],$row['reason'],$row['receipt_count']); } unset($row);
Reconcile::writeNew($out.'/statement.json',$statement);
function runOfflineCli(string $statementPath, string $ledgerPath, string $output): int {
    $command=[PHP_BINARY,'-c',ROOT_DIR.'/backend/sandbox/sepay/php.ini',ROOT_DIR.'/backend/tools/reconcile-offline.php',
        '--statement='.$statementPath,'--ledger='.$ledgerPath,'--output='.$output];
    $proc=proc_open($command,[1=>['pipe','w'],2=>['pipe','w']],$pipes,ROOT_DIR);
    if(!is_resource($proc)) throw new RuntimeException('CLI failed to start');
    $stdout=stream_get_contents($pipes[1]); $stderr=stream_get_contents($pipes[2]);
    fclose($pipes[1]); fclose($pipes[2]); $code=proc_close($proc);
    file_put_contents($output.'.cli.txt',$stdout.$stderr);
    return $code;
}
verify(runOfflineCli($out.'/statement.json',$ledgerPath,$out.'/matched.json')===0,'Matched CLI result');
verify(Reconcile::read($out.'/matched.json')['credits_written']===0,'Offline report must not credit');
verify(runOfflineCli($out.'/statement.json',$ledgerPath,$out.'/matched.json')===2,'CLI overwrite allowed');
$statement['rows'][]=array_replace($statement['rows'][0],['provider_id'=>'1009','reference'=>'SYNTHETIC-MISSED']);
Reconcile::writeNew($out.'/statement-missing.json',$statement);
verify(runOfflineCli($out.'/statement-missing.json',$ledgerPath,$out.'/missing.json')===3,'Missing CLI status');
verify(Reconcile::read($out.'/missing.json')['counts']['MISSING_WEBHOOK']===1,'Missing detection');
$statement['account']='000000000002'; Reconcile::writeNew($out.'/statement-invalid.json',$statement);
verify(runOfflineCli($out.'/statement-invalid.json',$ledgerPath,$out.'/invalid.json')===2 && !file_exists($out.'/invalid.json'),'Scope rejection');
verify(DB::table('giao_dich_sepay')->count()===6 && DB::table('thu_hop_dong')->count()===1,'Reconciliation mutated ledger');
offlinePass('CLI statuses 0/3/2, missed transfer, no database changes');
$report=['checks'=>$checks,'assertions'=>$GLOBALS['assertions'],'database'=>$db,'port'=>54330,'primary_database_accessed'=>false,'provider_requests'=>0];
Reconcile::writeNew($out.'/result.json',$report);
echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR).PHP_EOL;
