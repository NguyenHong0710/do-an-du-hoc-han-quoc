<?php
namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** File-only comparison. Never imports transactions, sends webhooks or credits money. */
final class OfflineReconciliation
{
    public static function utc(string $value): string
    {
        $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d\TH:i:s\Z') !== $value) {
            throw new InvalidArgumentException('Use an exact UTC timestamp: YYYY-MM-DDTHH:MM:SSZ.');
        }
        return $value;
    }

    public static function read(string $path): array
    {
        if (!is_file($path) || is_link($path) || filesize($path) > 16 * 1024 * 1024) {
            throw new InvalidArgumentException('Input must be a regular JSON file, at most 16 MiB.');
        }
        $data = json_decode(file_get_contents($path), true, 32, JSON_THROW_ON_ERROR | JSON_BIGINT_AS_STRING);
        if (!is_array($data)) throw new InvalidArgumentException('Expected a JSON object.');
        return $data;
    }

    public static function validate(array $data, string $kind): array
    {
        if (($data['schema'] ?? null) !== 'hp-reconciliation-v1' || ($data['kind'] ?? null) !== $kind
            || !in_array($data['mode'] ?? null, ['simulation', 'sandbox', 'live'], true)
            || !is_string($data['account'] ?? null) || !preg_match('/^[0-9]{3,40}$/D', $data['account'])
            || ($data['gateway'] ?? null) !== 'MBBank' || !is_bool($data['complete'] ?? null)
            || !is_array($data['rows'] ?? null) || !array_is_list($data['rows']) || count($data['rows']) > 10000) {
            throw new InvalidArgumentException('Invalid metadata or row limit (10,000).');
        }
        $from = self::utc($data['from'] ?? '');
        $to = self::utc($data['to'] ?? '');
        if ($from >= $to) throw new InvalidArgumentException('Window must be non-empty: [from, to).');
        foreach ($data['rows'] as $row) {
            if (!is_array($row)) throw new InvalidArgumentException('Invalid row.');
            foreach (['provider_id', 'reference', 'amount', 'at', 'code', 'direction'] as $key) {
                if (!is_string($row[$key] ?? null) || strlen($row[$key]) > 200 || preg_match('/[\x00-\x1f]/', $row[$key])) {
                    throw new InvalidArgumentException('Row fields must be bounded strings, including IDs and integer VND.');
                }
            }
            if (!(preg_match('/^[1-9][0-9]{0,29}$/D', $row['provider_id']) || (preg_match('/^api:[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/Di', $row['provider_id']) || ($kind === 'statement' && $row['provider_id'] === '' && $row['reference'] !== '')))
                || !preg_match('/^(0|[1-9][0-9]{0,17})$/D', $row['amount'])
                || !in_array($row['direction'], ['in', 'out'], true)
                || trim($row['reference']) !== $row['reference']
                || self::utc($row['at']) < $from || $row['at'] >= $to) {
                throw new InvalidArgumentException('Invalid ID, amount, direction, reference or timestamp/window.');
            }
            if ($kind === 'ledger' && (!is_string($row['status'] ?? null) || !is_string($row['reason'] ?? null)
                || !is_int($row['receipt_count'] ?? null) || $row['receipt_count'] < 0)) {
                throw new InvalidArgumentException('Ledger status/reason/receipt_count required.');
            }
        }
        return $data;
    }

    private static function signature(array $row): string
    {
        return json_encode(array_map(fn ($key) => $row[$key], ['provider_id','reference','amount','at','code','direction']), JSON_THROW_ON_ERROR);
    }

    public static function compare(array $statement, array $ledger): array
    {
        self::validate($statement, 'statement');
        self::validate($ledger, 'ledger');
        foreach (['schema','mode','account','gateway','from','to'] as $key) {
            if ($statement[$key] !== $ledger[$key]) throw new InvalidArgumentException('Scope mismatch: '.$key);
        }
        // A normalized MB statement may lack a SePay ID. Join only by exact bank reference,
        // in the already validated account/mode/window scope; never by amount alone.
        $ledgerRefs = [];
        foreach ($ledger['rows'] as $row) $ledgerRefs[$row['reference']][$row['provider_id']] = true;
        foreach ($statement['rows'] as &$row) {
            if ($row['provider_id'] === '') {
                $ids = array_keys($ledgerRefs[$row['reference']] ?? []);
                $row['provider_id'] = count($ids) === 1 ? (string)$ids[0] : 'bank:'.$row['reference'];
            }
        }
        unset($row);
        $indexes = [];
        $duplicates = 0;
        foreach (['statement'=>$statement, 'ledger'=>$ledger] as $side=>$data) {
            $ids = []; $refs = []; $conflicts = [];
            foreach ($data['rows'] as $row) {
                $id = $row['provider_id'];
                if (isset($ids[$id])) {
                    if (self::signature($ids[$id]) === self::signature($row) && $side === 'statement') $duplicates++;
                    else $conflicts[$id] = true;
                } else $ids[$id] = $row;
                if ($row['reference'] !== '') $refs[$row['reference']][$id] = true;
            }
            foreach ($refs as $members) {
                if (count($members) > 1) foreach ($members as $id=>$_) $conflicts[$id] = true;
            }
            $indexes[$side] = compact('ids','refs','conflicts');
        }
        $items = []; $counts = [];
        $all = array_unique([...array_keys($indexes['statement']['ids']), ...array_keys($indexes['ledger']['ids'])]);
        sort($all, SORT_STRING);
        foreach ($all as $id) {
            $s = $indexes['statement']['ids'][$id] ?? null;
            $l = $indexes['ledger']['ids'][$id] ?? null;
            $row = $s ?? $l;
            $cross = false;
            if ($row['reference'] !== '') {
                $refIds = array_unique([...array_keys($indexes['statement']['refs'][$row['reference']] ?? []),
                    ...array_keys($indexes['ledger']['refs'][$row['reference']] ?? [])]);
                $cross = count($refIds) > 1;
            }
            $state = match (true) {
                isset($indexes['statement']['conflicts'][$id]) || isset($indexes['ledger']['conflicts'][$id]) || $cross => 'IDENTITY_CONFLICT',
                $row['reference'] === '' => 'MISSING_BANK_REFERENCE',
                !$s => 'LEDGER_ONLY',
                !$l => 'MISSING_WEBHOOK',
                self::signature($s) !== self::signature($l) => 'DATA_CONFLICT',
                $l['receipt_count'] > 1 => 'DUPLICATE_RECEIPT',
                $l['status'] === 'DA_GHI_NHAN' && $l['receipt_count'] === 1 && $l['reason'] === ''
                    && $l['direction'] === 'in' && $l['amount'] !== '0' => 'MATCHED_RECEIPT',
                default => 'NEEDS_ADMIN_REVIEW',
            };
            $counts[$state] = ($counts[$state] ?? 0) + 1;
            $items[] = ['provider_id'=>str_starts_with((string)$id, 'bank:') ? null : (string)$id, 'reference'=>$row['reference'], 'amount'=>$row['amount'],
                'at'=>$row['at'], 'result'=>$state, 'ledger_status'=>$l['status'] ?? null, 'ledger_reason'=>$l['reason'] ?? null];
        }
        $needsReview = !$statement['complete'] || !$ledger['complete'] || count($all) === 0
            || array_sum($counts) !== ($counts['MATCHED_RECEIPT'] ?? 0);
        return ['schema'=>'hp-reconciliation-report-v1', 'mode'=>$statement['mode'],
            'account_suffix'=>substr($statement['account'], -4), 'from'=>$statement['from'], 'to'=>$statement['to'],
            'complete_inputs'=>$statement['complete'] && $ledger['complete'], 'needs_review'=>$needsReview,
            'admin_verification_required'=>true, 'credits_written'=>0, 'duplicate_statement_rows'=>$duplicates,
            'counts'=>$counts, 'items'=>$items];
    }

    public static function writeNew(string $path, array $data): void
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR).PHP_EOL;
        $handle = @fopen($path, 'xb');
        if (!$handle) throw new InvalidArgumentException('Output exists or its private parent directory is unavailable.');
        try {
            $offset = 0;
            while ($offset < strlen($json)) {
                $written = fwrite($handle, substr($json, $offset));
                if (!$written) throw new \RuntimeException('Incomplete output; discard this report.');
                $offset += $written;
            }
            if (!fflush($handle)) throw new \RuntimeException('Cannot flush output.');
        } finally { fclose($handle); }
    }
}
