<?php

namespace Tests\Browser;

use App\Support\XuLySePay;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\TiepNhanTestCase;

/** Opt-in stdin bridge for a real React -> Laravel workflow, with no TCP database. */
class PaymentBrowserBridge extends TiepNhanTestCase
{
    public function createApplication(): \Illuminate\Foundation\Application
    {
        $app = parent::createApplication();
        // Parent setup uses Storage::fake: isolate its directory from PHPUnit running alongside this bridge.
        \Illuminate\Support\Facades\ParallelTesting::resolveTokenUsing(fn () => 'payment-browser-'.getmypid());
        return $app;
    }

    public function test_browser_memory_bridge(): void
    {
        if (getenv('HP_BROWSER_MEMORY') !== '1') $this->markTestSkipped('Only launched by payments-memory-e2e.test.mjs.');
        $this->assertSame(['sqlite'], array_keys(config('database.connections')));
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
        foreach (['000001_create_contract_workflow', '000002_create_sepay_payments', '000003_round_hp_payments_to_vnd'] as $migration) {
            (require database_path('migrations/2026_10_29_'.$migration.'.php'))->up();
        }
        config(['payments.mode' => 'simulation', 'payments.live_approved' => false, 'payments.webhook_secret' => str_repeat('memory-test-', 5),
            'payments.account_number' => '000000000000', 'payments.account_name' => 'MEMORY TEST ONLY', 'payments.gateway' => 'MBBank']);
        $emit = fn ($result) => fwrite(STDOUT, 'HPJSON:'.json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE).PHP_EOL);
        $emit(['ready' => true, 'database' => ':memory:', 'mode' => 'simulation', 'file' => $this->file->id]);
        while (($line = fgets(STDIN)) !== false) {
            $input = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
            if (($input['action'] ?? '') === 'stop') break;
            try {
                if (($input['action'] ?? '') === 'bank') {
                    $notice = DB::table('thong_bao_thanh_toan')->where('dot', (int) $input['stage'])->latest('id')->firstOrFail();
                    $payload = ['id' => 800000 + $notice->id, 'gateway' => 'MBBank', 'accountNumber' => '000000000000', 'subAccount' => '',
                        'code' => $notice->ma_thanh_toan, 'content' => 'Memory '.$notice->ma_thanh_toan, 'transferType' => 'in', 'transferAmount' => (string) $notice->vnd,
                        'transactionDate' => now('Asia/Ho_Chi_Minh')->format('Y-m-d H:i:s'), 'referenceCode' => 'MEMORY-'.$notice->id, 'status_present' => false];
                    XuLySePay::receive($payload, json_encode($payload, JSON_THROW_ON_ERROR));
                    $emit(['status' => 200, 'body' => ['receipts' => DB::table('thu_hop_dong')->count()]]);
                    continue;
                }
                if (($input['action'] ?? '') === 'milestone') {
                    $this->assertContains($input['code'], ['NHAN_INVOICE', 'NHAN_VISA']);
                    $response = $this->stage($input['code']);
                } else {
                    $this->assertMatchesRegularExpression('#^/(ho-so-du-hoc/1/(hop-dong|thanh-toan)|thanh-toan/(cong-no|giao-dich|nghiem-thu))#', $input['path']);
                    $user = match ($input['role']) { 'ADMIN' => $this->admin, 'STAFF' => $this->staff, 'STUDENT' => $this->student };
                    $data = $input['data'] ?? [];
                    foreach ($input['files'] ?? [] as $file) $data['files'][] = UploadedFile::fake()->createWithContent($file['name'], base64_decode($file['base64'], true));
                    $response = $this->api($input['method'], $input['path'], $data, $user);
                }
                $emit(['status' => $response->status(), 'body' => $response->json()]);
            } catch (\Throwable $e) {
                $emit(['status' => 500, 'body' => ['message' => $e->getMessage()]]);
            }
        }
        $this->assertSame(':memory:', DB::connection()->getDatabaseName());
    }
}
