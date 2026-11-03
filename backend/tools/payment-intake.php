<?php
// No Laravel bootstrap, .env, DB or provider access. Operator tool on the Windows host only.
if(PHP_SAPI!=='cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/vendor/autoload.php';
use App\Support\PaymentIntake;
use App\Support\OfflineReconciliation;
$o=getopt('',['action:','file:','until:','operator:','reason:','ack-reconciled','policy:']);
try {
    $file=$o['file']??dirname(__DIR__).'/storage/app/private/payment-intake.json';
    $action=$o['action']??'status';
    if(!in_array($action,['status','pause','open','open-continuous'],true)) throw new InvalidArgumentException('Use status, pause, open or open-continuous.');
    if ($action==='open-continuous') {
        if(!array_key_exists('ack-reconciled',$o))throw new InvalidArgumentException('Continuous QR requires explicit reconciliation acknowledgement.');
        PaymentIntake::openContinuous($file,$o['policy']??'',$o['operator']??'',$o['reason']??'');
        $action='status';
    }
    if($action!=='status') {
        $until=null;
        if($action==='open') {
            if(!array_key_exists('ack-reconciled',$o)) throw new InvalidArgumentException('Opening requires --ack-reconciled after the operator checks missed payments.');
            $utc=OfflineReconciliation::utc($o['until']??'');
            $until=(new DateTimeImmutable($utc))->getTimestamp();
        }
        PaymentIntake::change($file,$action==='open',$until,$o['operator']??'',$o['reason']??'');
    }
    echo json_encode(PaymentIntake::inspect($file,'live',fn($s)=>$s),JSON_THROW_ON_ERROR).PHP_EOL;
} catch(Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); exit(1); }
