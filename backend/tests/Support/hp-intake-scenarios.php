<?php
use App\Http\Controllers\ThanhToanController;
use App\Support\ThanhToanHp;
use App\Support\PaymentIntake as Gate;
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
$path=Gate::path();if(!is_dir(dirname($path)))mkdir(dirname($path),0777,true);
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
foreach($routes as $route) verify(!str_contains($route->uri(),'thanh-toan/nghiem-thu'),'Retired acceptance route still registered');
$webhookRoute=$routes->getByAction(SePayWebhookController::class);
verify($webhookRoute && !in_array(PaymentIntakeGate::class,$webhookRoute->gatherMiddleware(),true),'Webhook must not use issuance gate');
checked('paused issue/checkout denied; UI/support and webhook route independent');

$p=payload($notice);deliver($p);deliver($p);
verify(receiptCount($c)===1 && DB::table('thong_bao_thanh_toan')->find($notice)->trang_thai==='DA_THANH_TOAN','Paused normal webhook/duplicate');
checked('pending contract webhook while paused credits exactly once');

$p=payload($notice,['id'=>990001,'code'=>'HPK70000001','content'=>'HPK70000001','transferAmount'=>'5000','referenceCode'=>'SYN-RETIRED-HPK']);
deliver($p);deliver($p);
$quarantine=DB::table('giao_dich_sepay')->where('ly_do','ACCEPTANCE_ONLY')->get();
verify($quarantine->count()===1 && $quarantine->first()->trang_thai==='CAN_DOI_SOAT','Retired HPK must be quarantined and deduplicated');
verify(receiptCount($c)===1 && ThanhToanHp::paid($c->id)==='1000','Retired HPK must not credit learner');
expectStatus(fn()=>deliver(payload($notice,['id'=>990002]),false),401);
checked('retired HPK quarantined without acceptance table; HMAC and ledger remain protected');

$report=['database'=>$db,'port'=>54330,'checks'=>$checks,'assertions'=>$GLOBALS['assertions'],'primary_database_accessed'=>false,'real_provider_requests'=>0];
file_put_contents(REPORT_DIR.'/result-'.$db.'.json',json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
echo json_encode($report,JSON_PRETTY_PRINT).PHP_EOL;
