<?php

namespace App\Support;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class MaThanhToanHp
{
    public const MAX_ATTEMPTS = 20;

    public function generate(string $mode): string
    {
        return ($mode === 'live' ? 'HPL' : 'HPT').sprintf('%08d', random_int(0, 99999999));
    }

    /** Caller owns the transaction, including replacement state and notifications. */
    public function createNotice(array $attributes): array
    {
        for ($attempt = 0; $attempt < self::MAX_ATTEMPTS; $attempt++) {
            $code = $this->generate($attributes['moi_truong']);
            try {
                // The global UNIQUE index includes every historical notice, regardless of status.
                // Insert is the collision check: a SELECT first would race concurrent issuers.
                $id = DB::table('thong_bao_thanh_toan')->insertGetId([...$attributes, 'ma_thanh_toan' => $code]);

                return [$id, $code];
            } catch (QueryException $e) {
                $driverMessage = (string) ($e->errorInfo[2] ?? '');
                $duplicateCode = ((int) ($e->errorInfo[1] ?? 0) === 1062
                        && str_contains($driverMessage, 'thong_bao_thanh_toan_ma_thanh_toan_unique'))
                    || (DB::getDriverName() === 'sqlite'
                        && str_contains($driverMessage, 'UNIQUE constraint failed: thong_bao_thanh_toan.ma_thanh_toan'));
                if (! $duplicateCode) {
                    throw $e;
                }
            }
        }

        abort(503, 'Chưa cấp được mã thanh toán duy nhất. Vui lòng thử lại.');
    }

    public static function pattern(string $mode): string
    {
        // Preserve legacy 23-character codes; boundaries prevent matching their first 8 digits.
        return ($mode === 'live' ? 'HPL' : 'HPT').'(?:[A-F0-9]{20}|[0-9]{8})';
    }
}
