<?php
namespace App\Console\Commands;

use App\Support\OfflineReconciliation;
use App\Support\PaymentLedgerSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExportPaymentLedger extends Command
{
    protected $signature = 'hp:payments-ledger {--mode=} {--account=} {--from=} {--to=} {--file=} {--authorized-read : Operator explicitly authorizes reading the configured database}';
    protected $description = 'Export a minimal read-only ledger into storage/app/private/reconciliation; never fetch or import bank transactions.';

    public function handle(): int
    {
        if (!$this->option('authorized-read')) {
            $this->error('Database read not authorized. No query performed.'); return self::FAILURE;
        }
        $name = (string)$this->option('file');
        if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,79}\.json$/D', $name)) {
            $this->error('Use a new plain JSON filename.'); return self::FAILURE;
        }
        $dir = storage_path('app/private/reconciliation');
        if (!is_dir($dir) || is_link($dir) || file_exists($dir.'/'.$name)) {
            $this->error('Prepare an access-restricted private directory and a new filename first.'); return self::FAILURE;
        }
        try {
            $data = PaymentLedgerSnapshot::capture(DB::connection(), (string)$this->option('mode'),
                (string)$this->option('account'), (string)$this->option('from'), (string)$this->option('to'));
            OfflineReconciliation::writeNew($dir.'/'.$name, $data);
            $this->info('Read-only snapshot saved. Verify against SePay and MB before taking any action.');
            return self::SUCCESS;
        } catch (\Throwable $e) {
            // Never print SQL, credentials or connection details to console logs.
            $this->error('Export failed. Check input/window and private application logs. No payment was written.');
            return self::FAILURE;
        }
    }
}
