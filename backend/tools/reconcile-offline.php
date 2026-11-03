<?php
// Standalone CLI: autoload only, no Laravel bootstrap, .env, database or provider request.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require dirname(__DIR__).'/vendor/autoload.php';
use App\Support\OfflineReconciliation as R;
$options = getopt('', ['statement:', 'ledger:', 'output:']);
try {
    foreach (['statement','ledger','output'] as $key) {
        if (!is_string($options[$key] ?? null)) throw new InvalidArgumentException('Required: --statement= --ledger= --output=');
    }
    $s = R::read($options['statement']); $l = R::read($options['ledger']);
    $report = R::compare($s, $l);
    $report['input_sha256'] = ['statement'=>hash_file('sha256',$options['statement']), 'ledger'=>hash_file('sha256',$options['ledger'])];
    R::writeNew($options['output'], $report);
    echo json_encode(['needs_review'=>$report['needs_review'],'counts'=>$report['counts'],'credits_written'=>0], JSON_THROW_ON_ERROR).PHP_EOL;
    exit($report['needs_review'] ? 3 : 0);
} catch (Throwable $e) {
    fwrite(STDERR, 'Reconciliation rejected: '.$e->getMessage().PHP_EOL); exit(2);
}
