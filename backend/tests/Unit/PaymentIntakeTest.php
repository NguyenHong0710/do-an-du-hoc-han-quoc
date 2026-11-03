<?php
namespace Tests\Unit;
use App\Support\PaymentIntake as G;
use PHPUnit\Framework\TestCase;
final class PaymentIntakeTest extends TestCase {
    private string $dir;
    protected function setUp(): void {$this->dir=sys_get_temp_dir().'/hp-intake-'.bin2hex(random_bytes(5));mkdir($this->dir);}
    protected function tearDown(): void {foreach(glob($this->dir.'/*') as $f) unlink($f);rmdir($this->dir);}
    private function state(string $mode='live'): array {return G::inspect($this->dir.'/gate.json',$mode,fn($s)=>$s);}
    public function testMissingLiveClosesButExistingSimulationRemainsCompatible():void {
        self::assertFalse($this->state()['open']);self::assertTrue($this->state('simulation')['open']);self::assertFalse($this->state('disabled')['open']);
    }
    public function testPauseOpenAndExpiryAreIndependentOfPaymentConfiguration():void {
        G::change($this->dir.'/gate.json',true,time()+3600,'SYNTHETIC ADMIN','Synthetic opening');
        self::assertTrue($this->state()['open']);
        G::change($this->dir.'/gate.json',false,null,'SYNTHETIC ADMIN','Synthetic close');
        self::assertFalse($this->state()['open']);self::assertFalse($this->state('simulation')['open']);
        foreach ([['opened_at'=>time()-10,'until'=>time()-1],['opened_at'=>time()+1,'until'=>time()+60],['opened_at'=>time(),'until'=>time()+50000]] as $bad) {
            file_put_contents($this->dir.'/gate.json',json_encode(['version'=>1,'open'=>true,...$bad]));
            self::assertFalse($this->state()['open']);
        }
    }
    public function testCorruptOrOversizedFileFailsClosed():void {
        foreach (['broken',str_repeat(' ',4097),'{"version":1,"open":"true"}'] as $raw) {
            file_put_contents($this->dir.'/gate.json',$raw);self::assertFalse($this->state()['open']);
        }
    }
    public function testOpenRequiresBoundedFutureWindowAndOperator():void {
        foreach ([[time()-1,'admin'],[time()+50000,'admin'],[time()+600,'']] as [$until,$actor]) {
            try {G::change($this->dir.'/gate.json',true,$until,$actor,'Synthetic');self::fail('Invalid open accepted');}
            catch(\InvalidArgumentException $e){self::assertNotEmpty($e->getMessage());}
        }
    }
    public function testPauseWaitsForInFlightIssuanceLock():void {
        $file=$this->dir.'/gate.json';G::change($file,true,time()+600,'SYN','Open');
        $code='$f=fopen($argv[1],"rb");flock($f,LOCK_SH);echo "READY\n";flush();usleep(900000);fclose($f);';
        $p=proc_open([PHP_BINARY,'-n','-r',$code,$file],[1=>['pipe','w'],2=>['pipe','w']],$pipes,null,null,['create_no_window'=>true]);
        self::assertIsResource($p);self::assertSame("READY\n",fgets($pipes[1]));
        $start=microtime(true);G::change($file,false,null,'SYN','Close');
        self::assertGreaterThan(0.6,microtime(true)-$start);self::assertFalse($this->state()['open']);
        fclose($pipes[1]);fclose($pipes[2]);self::assertSame(0,proc_close($p));
    }
}
