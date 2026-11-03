<?php
namespace App\Support;

use Illuminate\Database\ConnectionInterface;

/** One consistent SELECT, no payload decryption and no writes. */
final class PaymentLedgerSnapshot
{
    public static function capture(ConnectionInterface $connection, string $mode, string $account, string $from, string $to): array
    {
        $data = ['schema'=>'hp-reconciliation-v1','kind'=>'ledger','mode'=>$mode,'gateway'=>'MBBank',
            'account'=>$account,'from'=>$from,'to'=>$to,'complete'=>true,'rows'=>[]];
        OfflineReconciliation::validate($data, 'ledger');
        $sqlDate = fn ($utc) => str_replace('T', ' ', substr($utc, 0, 19));
        $rows = $connection->select(
            'SELECT g.provider_id, g.bank_reference, g.vnd, g.giao_dich_luc, g.ma_thanh_toan, g.chieu, g.trang_thai, g.ly_do,
            (SELECT COUNT(*) FROM thu_hop_dong r WHERE r.giao_dich_sepay_id = g.id) AS receipt_count
            FROM giao_dich_sepay g WHERE g.moi_truong = ? AND g.gateway = ? AND g.tai_khoan = ?
            AND g.giao_dich_luc >= ? AND g.giao_dich_luc < ? ORDER BY g.id LIMIT 10001',
            [$mode, 'MBBank', $account, $sqlDate($from), $sqlDate($to)]
        );
        if (count($rows) > 10000) throw new \InvalidArgumentException('More than 10,000 rows: split the time window.');
        foreach ($rows as $r) {
            $amount = (string) \Brick\Math\BigDecimal::of((string)$r->vnd)->toScale(0);
            $data['rows'][] = ['provider_id'=>(string)$r->provider_id,'reference'=>(string)$r->bank_reference,
                'amount'=>$amount,'at'=>str_replace(' ', 'T', $r->giao_dich_luc).'Z','code'=>(string)$r->ma_thanh_toan,
                'direction'=>$r->chieu,'status'=>$r->trang_thai,'reason'=>(string)$r->ly_do,'receipt_count'=>(int)$r->receipt_count];
        }
        return OfflineReconciliation::validate($data, 'ledger');
    }
}
