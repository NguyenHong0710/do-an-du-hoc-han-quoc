<?php
// Synthetic HTTP fixture only; substituted into a private test directory.
require '{{ROOT}}/backend/vendor/autoload.php';
$c = new Illuminate\Container\Container;
$c->instance('config',new Illuminate\Config\Repository(['hp_http'=>['trust_loopback_proxy'=>true]]));
Illuminate\Container\Container::setInstance($c);
$r = Illuminate\Http\Request::createFromGlobals();
(new App\Http\Middleware\TrustHpProxy)->handle($r,fn($r)=>null);
$raw = file_get_contents('php://input');
$ts = $r->header('X-SePay-Timestamp','');
header('Content-Type: application/json');
echo json_encode(['fixture'=>true,'secure'=>$r->isSecure(),'host'=>$r->getHost(),'port'=>$r->getPort(),
 'ip'=>$r->getClientIp(),'uri'=>$r->getRequestUri(),'method'=>$r->method(),'raw_hash'=>hash('sha256',$raw),
 'hmac_valid'=>hash_equals(hash_hmac('sha256',$ts.'.'.$raw,'synthetic-offline-secret'),$r->header('X-SePay-Signature','')),
 'forwarded'=>$r->header('Forwarded'),'forwarded_host'=>$r->header('X-Forwarded-Host'),
 'authorization_preserved'=>$r->header('Authorization')==='Bearer synthetic-only',
 'display_errors'=>ini_get('display_errors'),'expose_php'=>ini_get('expose_php')],JSON_THROW_ON_ERROR);
