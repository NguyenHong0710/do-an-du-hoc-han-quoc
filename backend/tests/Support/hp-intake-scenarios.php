<?php
use App\Http\Controllers\ThanhToanController;
use App\Support\ThanhToanHp;
use App\Support\PaymentIntake as Gate;
use App\Support\NghiemThuSePay as Acceptance;
use App\Http\Controllers\NghiemThuSePayController as AcceptanceController;
use App\Http\Controllers\SePayWebhookController;
use App\Http\Middleware\PaymentIntakeGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
$checks=[];
function checked(string $name): void { $GLOBALS['checks'][$name]='PASS'; echo "PASS $name\n"; }
function expectStatus(callable $fn,int $expected):void {
    try {$v=$fn();$status=$v->getStatusCode();}
    catch(\Symfony\Component\HttpKernel\Exception\HttpException $e){$status=$e->getStatusCode();}
    verify($status===$expected,"Expected $expected got $status");
}
function deliver(array $p,bool $valid=true):void {
    unset($p['status_present']);$raw=json_encode($p,JSON_THROW_ON_ERROR);$ts=(string)time();
    $r=Request::create('/api/webhooks/sepay','POST',server:['CONTENT_TYPE'=>'application/json',
        'HTTP_X_SEPAY_TIMESTAMP'=>$ts,'HTTP_X_SEPAY_SIGNATURE'=>'sha256='.hash_hmac('sha256',$ts.'.'.$raw,$valid?config('payments.webhook_secret'):'wrong')],content:$raw);
    (new SePayWebhookController)($r);
}
function probePayload(object $p,int $id,array $extra=[]):array {
    return ['id'=>$id,'gateway'=>'MBBank','accountNumber'=>'000000000000','subAccount'=>'','code'=>$p->ma,
        'content'=>$p->ma,'transferType'=>'in','transferAmount'=>'5000','transactionDate'=>now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'),
        'referenceCode'=>'SYN-PROBE-'.$id,...$extra];
}
function probeFixture(string $code):object {
    $id=DB::table('sepay_nghiem_thu')->insertGetId(['ma'=>$code,'moi_truong'=>'simulation','tai_khoan'=>'000000000000','gateway'=>'MBBank',
        'vnd'=>5000,'nguoi_tao_id'=>1,'tao_luc'=>now('UTC')->subMinute(),'het_han_luc'=>now('UTC')->addHour()]);
    return DB::table('sepay_nghiem_thu')->find($id);
}
$path=Gate::path();mkdir(dirname($path),0777,true);
Gate::change($path,false,null,'SYNTHETIC','Acceptance while learner QR paused');
config(['payments.acceptance_enabled'=>true]);
$acceptance=new AcceptanceController;
expectStatus(fn()=>$acceptance->store(req(['xac_nhan_khoan_rieng'=>true],2)),403);
$probeId=$acceptance->store(req(['xac_nhan_khoan_rieng'=>true]))->getData(true)['data']['id'];
$probe=DB::table('sepay_nghiem_thu')->find($probeId);
expectStatus(fn()=>$acceptance->store(req(['xac_nhan_khoan_rieng'=>true])),409);
checked('admin-only single separate 5000 VND acceptance');

Gate::change($path,true,time()+3600,'SYNTHETIC','Open synthetic learner fixture');
[$f,$c]=fixture();$notice=issue($c);
$gate=new PaymentIntakeGate;$ctl=new ThanhToanController;
expectStatus(fn()=>$gate->handle(req([],2),fn($r)=>$ctl->checkout($r,(string)$f->id,(string)$notice)),200);
Gate::change($path,false,null,'SYNTHETIC','Pause test');
$before=DB::table('thong_bao_thanh_toan')->count();
foreach(['quote','send','checkout'] as $method) {
    expectStatus(fn()=>$gate->handle(req(),fn($r)=>throw new RuntimeException('Closed gate entered '.$method)),503);
}
$state=$ctl->index(req([],2),(string)$f->id)->getData(true)['data'];
verify($state['enabled']===true && $state['cap_qr_moi']===false && $state['items'][0]['co_the_thanh_toan']===false,'Paused display flags');
verify($state['co_the_ghi']===true && DB::table('thong_bao_thanh_toan')->count()===$before,'Pause must keep support writable, no new notice');
$routes=$app['router']->getRoutes();
foreach(['quote','send','checkout'] as $method) {
    $route=$routes->getByAction(ThanhToanController::class.'@'.$method);
    verify($route && in_array(PaymentIntakeGate::class,$route->gatherMiddleware(),true),'Missing issuance middleware '.$method);
}
$acceptanceRoute=$routes->getByAction(AcceptanceController::class.'@store');
verify($acceptanceRoute && !in_array(PaymentIntakeGate::class,$acceptanceRoute->gatherMiddleware(),true),'Separate admin acceptance must not reopen learner QR');
$webhookRoute=$routes->getByAction(SePayWebhookController::class);
verify($webhookRoute && !in_array(PaymentIntakeGate::class,$webhookRoute->gatherMiddleware(),true),'Webhook must not use issuance gate');
checked('paused issue/checkout denied; UI/support and webhook route independent');

$p=payload($notice);deliver($p);deliver($p);
verify(receiptCount($c)===1 && DB::table('thong_bao_thanh_toan')->find($notice)->trang_thai==='DA_THANH_TOAN','Paused normal webhook/duplicate');
checked('pending contract webhook while paused credits exactly once');

$p=probePayload($probe,990001);deliver($p);deliver($p);
$view=Acceptance::view(DB::table('sepay_nghiem_thu')->find($probeId));
verify($view['trang_thai']==='DA_NHAN_WEBHOOK' && count($view['giao_dich'])===1,'Acceptance webhook state/dedup');
verify(DB::table('thu_hop_dong')->count()===1 && ThanhToanHp::paid($c->id)==='1000','Acceptance must not credit learner');
expectStatus(fn()=>$acceptance->confirm(req(['bank_reference'=>'WRONG','bang_chung'=>'Synthetic MB proof','da_thay_tien_mb'=>true]),(string)$probeId),422);
$confirmed=$acceptance->confirm(req(['bank_reference'=>$p['referenceCode'],'bang_chung'=>'Synthetic MB proof only','da_thay_tien_mb'=>true]),(string)$probeId)->getData(true)['data'];
verify($confirmed['trang_thai']==='DA_XAC_MINH_MB' && $confirmed['tru_cong_no_hoc_vien']===false,'Manual bank verification separated');
expectStatus(fn()=>$acceptance->confirm(req(['bank_reference'=>$p['referenceCode'],'bang_chung'=>'Synthetic again','da_thay_tien_mb'=>true]),(string)$probeId),409);
checked('5000 VND webhook, duplicate, bank-reference confirmation and no learner debt');

foreach ([['HPK70000001',990010,['transferAmount'=>'1000']],['HPK70000002',990011,['accountNumber'=>'000000000001']],
    ['HPK70000003',990012,['content'=>'HPK70000003 HPT12345678']],['HPK70000004',990013,['code'=>'HPK70000009']]] as [$code,$id,$extra]) {
    $badProbe=probeFixture($code);deliver(probePayload($badProbe,$id,$extra));
    verify(Acceptance::view($badProbe)['trang_thai']==='CAN_KIEM_TRA','Wrong input accepted '.$code);
}
$missing=probeFixture('HPK70000005');deliver(probePayload($missing,990014,['code'=>'HPK79999999','content'=>'HPK79999999']));
verify(Acceptance::view($missing)['trang_thai']==='CHO_WEBHOOK','Wrong code satisfied expected probe');
verify(DB::table('thu_hop_dong')->count()===1,'Bad acceptance created learner receipt');
checked('wrong amount/account/content and missing expected code fail safe');

$conflict=$p;$conflict['transferAmount']='10000';deliver($conflict);
verify(Acceptance::view(DB::table('sepay_nghiem_thu')->find($probeId))['trang_thai']==='CAN_KIEM_TRA','Post-confirmation provider conflict hidden');
verify(DB::table('sepay_nghiem_thu')->find($probeId)->xac_minh_luc!==null,'Original human confirmation erased');
$dup=probeFixture('HPK70000006');
deliver(probePayload($dup,990020,['referenceCode'=>$p['referenceCode']]));
verify(Acceptance::view($dup)['trang_thai']==='CAN_KIEM_TRA','Bank reference reused');
expectStatus(fn()=>deliver(probePayload($dup,990021),false),401);
verify(DB::table('thu_hop_dong')->count()===1,'Conflict affected ledger');
checked('provider conflict/reused bank reference/HMAC remain protected while paused');

$report=['database'=>$db,'port'=>54330,'checks'=>$checks,'assertions'=>$GLOBALS['assertions'],'primary_database_accessed'=>false,'real_provider_requests'=>0];
file_put_contents(REPORT_DIR.'/result-'.$db.'.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($report,JSON_PRETTY_PRINT).PHP_EOL;
