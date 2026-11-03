<?php
namespace Tests\Unit;
use App\Support\OfflineReconciliation as R;
use App\Http\Middleware\TrustHpProxy;
use Illuminate\Container\Container;
use Illuminate\Config\Repository;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;

final class OfflineReadinessTest extends TestCase
{
    private function input(string $kind): array {
        $r = ['provider_id'=>'1001','reference'=>'FAKE-REF-1','amount'=>'100000','at'=>'2026-11-02T01:00:00Z','code'=>'HPT00000001','direction'=>'in'];
        if ($kind === 'ledger') $r += ['status'=>'DA_GHI_NHAN','reason'=>'','receipt_count'=>1];
        return ['schema'=>'hp-reconciliation-v1','kind'=>$kind,'mode'=>'simulation','gateway'=>'MBBank',
            'account'=>'000000000000','from'=>'2026-11-02T00:00:00Z','to'=>'2026-11-03T00:00:00Z','complete'=>true,'rows'=>[$r]];
    }
    private function comparisonState(array $s, array $l): string { return R::compare($s,$l)['items'][0]['result']; }
    public function testMatchedReceiptDoesNotAuthorizeCredit(): void {
        $r = R::compare($this->input('statement'),$this->input('ledger'));
        self::assertFalse($r['needs_review']); self::assertTrue($r['admin_verification_required']); self::assertSame(0,$r['credits_written']);
        self::assertSame(['MATCHED_RECEIPT'=>1],$r['counts']);
    }
    public function testMissedAndLedgerOnly(): void {
        $s=$this->input('statement'); $l=$this->input('ledger'); $empty=$l; $empty['rows']=[];
        self::assertSame('MISSING_WEBHOOK',$this->comparisonState($s,$empty));
        $s['rows']=[]; self::assertSame('LEDGER_ONLY',$this->comparisonState($s,$l));
    }
    public function testDuplicateRowsAndIdentityConflicts(): void {
        $s=$this->input('statement'); $l=$this->input('ledger'); $s['rows'][]=array_reverse($s['rows'][0],true);
        self::assertSame(1,R::compare($s,$l)['duplicate_statement_rows']);
        self::assertFalse(R::compare($s,$l)['needs_review']);
        $s['rows'][1]['amount']='100001'; self::assertSame('IDENTITY_CONFLICT',$this->comparisonState($s,$l));
        $s['rows'][1]['provider_id']='1002'; self::assertSame('IDENTITY_CONFLICT',$this->comparisonState($s,$l));
        $s=$this->input('statement'); $l['rows'][0]['provider_id']='1003';
        self::assertSame(['IDENTITY_CONFLICT'=>2],R::compare($s,$l)['counts']);
        $l=$this->input('ledger'); $l['rows'][]=$l['rows'][0];
        self::assertSame('IDENTITY_CONFLICT',$this->comparisonState($s,$l));
    }
    public function testMismatchEachImmutableField(): void {
        foreach (['amount'=>'100001','at'=>'2026-11-02T02:00:00Z','code'=>'HPT00000002','direction'=>'out','reference'=>'FAKE-DIFFERENT'] as $k=>$v) {
            $s=$this->input('statement'); $l=$this->input('ledger'); $s['rows'][0][$k]=$v;
            self::assertSame('DATA_CONFLICT',$this->comparisonState($s,$l),$k);
        }
    }
    public function testIncompleteWindowAndZeroRowsNeverClear(): void {
        $s=$this->input('statement'); $l=$this->input('ledger'); $s['complete']=false;
        self::assertTrue(R::compare($s,$l)['needs_review']);
        $s['complete']=true; $s['rows']=$l['rows']=[];
        self::assertTrue(R::compare($s,$l)['needs_review']);
    }
    public function testUnsafeOrUnresolvedLedgerStatesNeedReview(): void {
        $s=$this->input('statement'); $l=$this->input('ledger');
        $l['rows'][0]['receipt_count']=2; self::assertSame('DUPLICATE_RECEIPT',$this->comparisonState($s,$l));
        $l['rows'][0]['receipt_count']=0; self::assertSame('NEEDS_ADMIN_REVIEW',$this->comparisonState($s,$l));
        $l['rows'][0]['receipt_count']=1; $l['rows'][0]['reason']='PROVIDER_ID_CONFLICT';
        self::assertSame('NEEDS_ADMIN_REVIEW',$this->comparisonState($s,$l));
        $s['rows'][0]['reference']=''; self::assertSame('MISSING_BANK_REFERENCE',$this->comparisonState($s,$l));
    }
    public function testRejectScopeAndUnsafeInput(): void {
        $variants = [
            fn(&$s)=>$s['account']='000000000001', fn(&$s)=>$s['mode']='live',
            fn(&$s)=>$s['to']='2026-11-04T00:00:00Z', fn(&$s)=>$s['rows'][0]['amount']=1.25,
            fn(&$s)=>$s['rows'][0]['amount']='1e6', fn(&$s)=>$s['rows'][0]['amount']='01',
            fn(&$s)=>$s['rows'][0]['at']='2026-11-03T00:00:00Z',
            fn(&$s)=>$s['rows'][0]['at']='2026-02-30T00:00:00Z',
            fn(&$s)=>$s['rows'][0]['at']='2026-11-02T01:00:00+07:00',
            fn(&$s)=>$s['rows'][0]['provider_id']='0', fn(&$s)=>$s['rows']=array_fill(0,10001,$s['rows'][0]),
        ];
        foreach ($variants as $mutate) {
            $s=$this->input('statement'); $mutate($s);
            try { R::compare($s,$this->input('ledger')); self::fail('Unsafe input accepted'); }
            catch (\InvalidArgumentException $e) { self::assertNotEmpty($e->getMessage()); }
        }
    }
    public function testTrustedProxyIsOptInAndLimitedToLoopbackScheme(): void {
        $container = new Container; $container->instance('config',new Repository(['hp_http'=>['trust_loopback_proxy'=>true]])); Container::setInstance($container);
        try {
            foreach (['127.0.0.1'=>true, '::1'=>true, '203.0.113.8'=>false] as $remote=>$secure) {
                $r=Request::create('http://hp.example.invalid/api','GET',server:[
                    'REMOTE_ADDR'=>$remote,'HTTP_X_FORWARDED_PROTO'=>'https','HTTP_X_FORWARDED_PORT'=>'443',
                    'HTTP_X_FORWARDED_HOST'=>'attacker.invalid','HTTP_X_FORWARDED_FOR'=>'198.51.100.7']);
                (new TrustHpProxy)->handle($r,fn($r)=>null);
                self::assertSame($secure,$r->isSecure()); self::assertSame('hp.example.invalid',$r->getHost());
                self::assertSame($remote,$r->getClientIp());
            }
            $container['config']->set('hp_http.trust_loopback_proxy',false);
            $r=Request::create('http://hp.example.invalid/api','GET',server:['REMOTE_ADDR'=>'127.0.0.1','HTTP_X_FORWARDED_PROTO'=>'https']);
            (new TrustHpProxy)->handle($r,fn($r)=>null); self::assertFalse($r->isSecure());
        } finally { Request::setTrustedProxies([],0); Container::setInstance(null); }
    }
    public function testBankStatementWithoutProviderIdMatchesOnlyReference(): void {
        $s=$this->input('statement'); $l=$this->input('ledger'); $s['rows'][0]['provider_id']='';
        self::assertSame('MATCHED_RECEIPT',$this->comparisonState($s,$l));
        $s['rows'][0]['reference']='FAKE-NEW';
        $report=R::compare($s,$l);
        self::assertSame(1,$report['counts']['MISSING_WEBHOOK']);
        self::assertSame(1,$report['counts']['LEDGER_ONLY']);
        $s['rows'][0]['reference']='';
        $this->expectException(\InvalidArgumentException::class); R::compare($s,$l);
    }
    public function testExclusiveOutputAndJsonRead(): void {
        $dir=sys_get_temp_dir().'/hp-file-test-'.bin2hex(random_bytes(5)); mkdir($dir);
        try {
            R::writeNew($dir.'/a.json',$this->input('statement'));
            self::assertSame($this->input('statement'),R::read($dir.'/a.json'));
            $before=hash_file('sha256',$dir.'/a.json');
            try { R::writeNew($dir.'/a.json',[]); self::fail('Overwrite accepted'); } catch (\InvalidArgumentException $e) {}
            self::assertSame($before,hash_file('sha256',$dir.'/a.json'));
        } finally { unlink($dir.'/a.json'); rmdir($dir); }
    }
}
