<?php
namespace Tests\Feature;

use App\Models\HopDong;
use App\Support\{SePayRecovery,PaymentIntake,OfflineReconciliation,PaymentLedgerSnapshot,ThanhToanHp,XuLySePay};
use Illuminate\Support\Facades\{DB,Http,Storage};
use Tests\Support\TiepNhanTestCase;

final class SePayRecoveryTest extends TiepNhanTestCase
{
    private string $dir;
    private string $oldStorage;
    private object $notice;
    private array $policy;
    private const BANK='a1111111-1111-4111-8111-111111111111';
    private const TX='b1111111-1111-4111-8111-111111111111';
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        foreach(['2026_10_29_000001_create_contract_workflow','2026_10_29_000002_create_sepay_payments','2026_10_29_000003_round_hp_payments_to_vnd'] as $m)
            (require database_path('migrations/'.$m.'.php'))->up();
        config(['payments.mode'=>'simulation','payments.account_number'=>'000000000000','payments.account_name'=>'SYNTHETIC ONLY',
            'payments.gateway'=>'MBBank','payments.webhook_secret'=>str_repeat('test-',10)]);
        $this->oldStorage=storage_path();
        $this->dir=sys_get_temp_dir().'/hp-recovery-'.bin2hex(random_bytes(6));
        mkdir($this->dir.'/app/private/sepay-recovery',0777,true);
        $this->app->useStoragePath($this->dir);
        $c=HopDong::create(['ho_so_du_hoc_id'=>$this->file->id,'luot_ky'=>1,'so_hop_dong'=>'RECOVERY-SYN',
            'tong_usd'=>'4500','trang_thai'=>'HOAN_TAT','nguoi_tao_id'=>$this->admin->id,'nguoi_xac_nhan_id'=>$this->admin->id,
            'hoan_tat_luc'=>now()->subDay(),'phien_ban'=>1]);
        $input=['hop_dong_id'=>$c->id,'dot'=>1,'ty_gia'=>'26000','nguon_ty_gia'=>'Synthetic only',
            'chot_luc'=>now()->subMinutes(10)->format('Y-m-d\TH:i:sP'),'thay_the_id'=>null];
        $url='/ho-so-du-hoc/'.$this->file->id.'/thanh-toan';
        $q=$this->api('POST',$url.'/xem-truoc',$input,$this->admin)->assertOk()->json('data');
        $id=$this->api('POST',$url.'/gui',[...$input,'vnd_da_xem'=>$q['vnd'],'tai_khoan_da_xem'=>$q['tai_khoan_nhan']],$this->admin)->assertCreated()->json('data.id');
        // This fixture represents an issued notice BEFORE an outage.
        DB::table('thong_bao_thanh_toan')->where('id',$id)->update(['gui_luc'=>now('UTC')->subMinutes(5)->format('Y-m-d H:i:s')]);
        $this->notice=DB::table('thong_bao_thanh_toan')->find($id);
        $this->policy=['enabled'=>true,'policy_id'=>'c1111111-1111-4111-8111-111111111111','bank_account_id'=>self::BANK,
            'api_token'=>str_repeat('synthetic-token-',3),'from_utc'=>now('UTC')->subDay()->format('Y-m-d\TH:i:s\Z')];
    }
    protected function tearDown(): void
    {
        $this->app->useStoragePath($this->oldStorage);
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->dir,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $f){$f->isDir()?rmdir($f->getPathname()):unlink($f->getPathname());}
        rmdir($this->dir);parent::tearDown();
    }
    private function row(array $changes=[]): array
    {
        return array_replace(['id'=>self::TX,'bank_account_id'=>self::BANK,'account_number'=>'000000000000','bank_brand_name'=>'MB',
            'transaction_date'=>now('Asia/Ho_Chi_Minh')->subMinute()->format('Y-m-d H:i:s'),'va'=>null,'transfer_type'=>'in',
            'amount_in'=>(int)$this->notice->vnd,'amount_out'=>0,'reference_number'=>'SYN-RECOVERY-REF',
            'transaction_content'=>'Thanh toan '.$this->notice->ma_thanh_toan,'code'=>$this->notice->ma_thanh_toan],$changes);
    }
    private function envelope(array $rows,array $meta=[]): array
    {
        return ['status'=>'success','data'=>$rows,'meta'=>['pagination'=>array_replace(['total'=>count($rows),'per_page'=>100,'current_page'=>1,'last_page'=>1,'has_more'=>false],$meta)]];
    }
    private function fake(array $rows): void
    {
        Http::fake([SePayRecovery::API.'transactions*'=>Http::response($this->envelope($rows))]);
    }
    private function runRecovery(): array {return SePayRecovery::run($this->policy,SePayRecovery::directory());}
    private function webhook(array $row): void
    {
        $p=SePayRecovery::normalize($row,self::BANK);$p['id']='987654321';
        XuLySePay::receive($p,json_encode($p,JSON_THROW_ON_ERROR));
    }
    public function test_recovery_missing_transfer_then_webhook_and_repeated_scan_credit_exactly_once(): void
    {
        $row=$this->row();$this->fake([$row]);
        $this->assertSame('ready',$this->runRecovery()['status']);
        $this->webhook($row);$this->runRecovery();
        $this->assertDatabaseCount('giao_dich_sepay',1);$this->assertDatabaseCount('thu_hop_dong',1);
        $this->assertDatabaseHas('thong_bao_thanh_toan',['id'=>$this->notice->id,'trang_thai'=>'DA_THANH_TOAN']);
        $this->assertSame('1000',ThanhToanHp::paid($this->notice->hop_dong_id));
        Http::assertSent(fn($r)=>$r->method()==='GET'&&str_starts_with($r->url(),SePayRecovery::API.'transactions'));
        $export=PaymentLedgerSnapshot::capture(DB::connection(),'simulation','000000000000',$this->policy['from_utc'],now('UTC')->format('Y-m-d\TH:i:s\Z'));
        $this->assertSame('api:'.self::TX,$export['rows'][0]['provider_id']);
    }
    public function test_recovery_webhook_first_then_api_has_one_ledger_row_and_one_receipt(): void
    {
        $row=$this->row();$this->webhook($row);$row['code']=null;$this->fake([$row]);
        $this->assertSame('ready',$this->runRecovery()['status']);
        $this->assertDatabaseCount('giao_dich_sepay',1);$this->assertDatabaseCount('thu_hop_dong',1);
    }
    public function test_recovery_cross_source_changed_amount_blocks_readiness_and_cannot_credit_twice(): void
    {
        $row=$this->row();$this->webhook($row);$row['amount_in']++;$this->fake([$row]);
        $this->assertSame('review_required',$this->runRecovery()['status']);
        $this->assertDatabaseCount('thu_hop_dong',1);
        $this->assertDatabaseHas('giao_dich_sepay',['ly_do'=>'DUPLICATE_BANK_REFERENCE']);
    }
    public function test_recovery_wrong_amount_and_mixed_hpk_do_not_credit_students(): void
    {
        $this->fake([$this->row(['amount_in'=>1])]);
        $this->assertSame('review_required',$this->runRecovery()['status']);
        $this->assertDatabaseCount('thu_hop_dong',0);
    }
    public function test_recovery_ignores_hpk_and_unrelated_transfers(): void
    {
        $this->fake([$this->row(['code'=>'HPK12345678','transaction_content'=>'HPK12345678'])]);
        $this->assertSame(0,$this->runRecovery()['relevant_rows']);
        $this->assertDatabaseCount('giao_dich_sepay',0);
    }
    public function test_recovery_network_failure_then_retry_retains_safe_state_and_converges(): void
    {
        Http::fake([SePayRecovery::API.'transactions*'=>Http::sequence()->push([],503)->push($this->envelope([$this->row()]))]);
        try{$this->runRecovery();$this->fail('Failure ignored');}catch(\RuntimeException $e){$this->assertSame('API_HTTP_503',$e->getMessage());}
        $this->assertSame('blocked',json_decode(file_get_contents(SePayRecovery::directory().'/state.json'),true)['status']);
        $this->assertDatabaseCount('thu_hop_dong',0);
        $this->assertSame('ready',$this->runRecovery()['status']);
        $this->assertDatabaseCount('thu_hop_dong',1);
    }
    public function test_recovery_incomplete_pagination_never_imports_partial_result(): void
    {
        Http::fake([SePayRecovery::API.'transactions*'=>Http::sequence()->push($this->envelope([$this->row()],['total'=>2,'last_page'=>2,'has_more'=>true]))->push([],429)]);
        try{$this->runRecovery();$this->fail('Partial import');}catch(\RuntimeException $e){$this->assertSame('API_HTTP_429',$e->getMessage());}
        $this->assertDatabaseCount('giao_dich_sepay',0);
    }
    public function test_recovery_pagination_and_late_arrival_are_rescanned_without_duplicate_credit(): void
    {
        $a=$this->row();$b=$this->row(['id'=>'b2222222-2222-4222-8222-222222222222','reference_number'=>'SYN-OTHER','transaction_content'=>'Other','code'=>null]);
        Http::fake([SePayRecovery::API.'transactions*'=>Http::sequence()
            ->push($this->envelope([$a],['total'=>2,'last_page'=>2,'has_more'=>true]))
            ->push($this->envelope([$b],['total'=>2,'current_page'=>2,'last_page'=>2]))
            ->push($this->envelope([$a,$b]))]);
        $this->assertSame(2,$this->runRecovery()['api_rows']);$this->runRecovery();
        $this->assertDatabaseCount('thu_hop_dong',1);
    }
    public function test_recovery_disabled_or_live_closed_stops_before_any_api_or_database_query(): void
    {
        DB::enableQueryLog();DB::flushQueryLog();$p=$this->policy;$p['enabled']=false;
        try{SePayRecovery::run($p,SePayRecovery::directory());$this->fail('Disabled ignored');}catch(\RuntimeException $e){$this->assertSame('RECOVERY_DISABLED',$e->getMessage());}
        config(['payments.mode'=>'disabled']);
        try{$this->runRecovery();$this->fail('Live gate ignored');}catch(\RuntimeException $e){$this->assertSame('LIVE_CLOSED',$e->getMessage());}
        Http::assertNothingSent();$this->assertSame([],DB::getQueryLog());
    }
    public function test_recovery_wrong_account_float_or_missing_reference_is_rejected_before_import(): void
    {
        foreach([['account_number'=>'999999999999'],['amount_in'=>1.5],['reference_number'=>''],['bank_brand_name'=>'Other']] as $change){
            try{SePayRecovery::normalize($this->row($change),self::BANK);$this->fail('Invalid identity accepted');}catch(\RuntimeException $e){$this->assertStringStartsWith('API_',$e->getMessage());}
        }
        $this->assertDatabaseCount('giao_dich_sepay',0);
    }
    public function test_recovery_persistent_qr_requires_current_boot_fresh_success_and_no_review(): void
    {
        $gate=$this->dir.'/app/private/payment-intake.json';$state=SePayRecovery::directory().'/state.json';
        file_put_contents($gate,json_encode(['version'=>2,'open'=>true,'recovery_policy_id'=>$this->policy['policy_id']]));
        $inspect=fn()=>PaymentIntake::inspect($gate,'live',fn($s)=>$s);
        $this->assertFalse($inspect()['open']);
        $s=['policy_id'=>$this->policy['policy_id'],'status'=>'ready','checked_at'=>time(),'monotonic_ns'=>hrtime(true)];
        SePayRecovery::save($state,$s);
        PaymentIntake::openContinuous($gate,$this->policy['policy_id'],'SYNTHETIC','New persistent recovery gate test');
        $this->assertTrue($inspect()['open']);$this->assertNull($inspect()['until']);
        foreach([['status'=>'review_required'],['checked_at'=>time()-181,'monotonic_ns'=>hrtime(true)-181000000000],['monotonic_ns'=>hrtime(true)+100000000000],['policy_id'=>self::TX]] as $bad){
            SePayRecovery::save($state,array_replace($s,$bad));$this->assertFalse($inspect()['open']);
        }
        $this->assertFalse(SePayRecovery::healthy($state,$this->policy['policy_id'],time()+500,hrtime(true)));
    }
}
