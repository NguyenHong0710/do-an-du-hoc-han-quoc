<?php
namespace App\Console\Commands;

use App\Support\SePayRecovery;
use Illuminate\Console\Command;

final class RecoverSePay extends Command
{
    protected $signature='hp:recover-sepay {--bind-account : Read API bank list and bind the configured MB account; no DB access}';
    protected $description='Recover missing transfers from the fixed SePay GET API; disabled until explicitly commissioned.';
    public function handle(): int
    {
        try {
            $dir=SePayRecovery::directory();$path=$dir.'/policy.private.json';
            if(!is_file($path)||is_link($path)||filesize($path)>16384)throw new \RuntimeException('POLICY_MISSING');
            $p=json_decode(file_get_contents($path),true,32,JSON_THROW_ON_ERROR);
            if($this->option('bind-account')) {
                if(($p['enabled']??true)!==false || config('payments.mode')!=='disabled')throw new \RuntimeException('BIND_REQUIRES_DISABLED');
                $p['bank_account_id']=SePayRecovery::bank($p['api_token']);
                SePayRecovery::save($path,$p);
                $this->info('PASS: linked MB account resolved. No DB access. Recovery and Live remain disabled.');
                return self::SUCCESS;
            }
            $s=SePayRecovery::run($p,$dir);
            $this->line(json_encode(array_intersect_key($s,array_flip(['status','api_rows','relevant_rows','pending_review','completed_through']))));
            return $s['status']==='ready'?self::SUCCESS:self::FAILURE;
        } catch(\Throwable $e) {
            // Do not report the exception object: HTTP exceptions may contain financial data.
            $this->error('Recovery stopped safely; QR must remain closed. Check credentials/network/pagination/reconciliation. No secrets printed.');
            return self::FAILURE;
        }
    }
}
