<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class NopTruongSqliteSchema
{
    private static function guard(): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('C3 tests require SQLite :memory:.');
        }
    }

    public static function history(array $queries): array
    {
        self::guard();
        $migration = require database_path('migrations/2026_10_11_000009_expand_lich_su_dang_ky_truong_c3.php');
        $extra = DB::pretend(fn () => Schema::create('c3_fields', fn (Blueprint $table) => $migration::columns($table)));
        $addition = array_shift($extra)['query'];
        $addition = substr($addition, strpos($addition, '(') + 1, -1);
        $split = strpos($addition, ', foreign key');
        $position = strpos($queries[0]['query'], ', CONSTRAINT chk_lich_su_dang_ky_truong_b2 CHECK');
        if ($split === false || $position === false || $extra) {
            throw new LogicException('Review C3 history adapter');
        }
        $prefix = substr($queries[0]['query'], 0, $position);
        $prefix = str_replace("'TAO', 'RUT', 'CAP_NHAT_KET_QUA'", "'".implode("', '", $migration::EVENTS)."'", $prefix);
        $prefix = preg_replace('/, foreign key/', ', '.substr($addition, 0, $split).', foreign key', $prefix, 1);
        $queries[0]['query'] = $prefix.substr($addition, $split).', CONSTRAINT chk_lich_su_dang_ky_truong_c3 CHECK ('.$migration::historyCheck().'))';

        // Run C1/C2/C3 regression tests against the additive manual-history schema too.
        $manual = require database_path('migrations/2026_10_12_000001_add_manual_registration_history.php');
        $query = $queries[0]['query'];
        $position = strpos($query, ', CONSTRAINT chk_lich_su_dang_ky_truong_c3 CHECK');
        $prefix = substr($query, 0, $position);
        $prefix = str_replace("'".implode("', '", $migration::EVENTS)."'", "'".implode("', '", $manual::events())."'", $prefix);
        $prefix = preg_replace('/, foreign key/', ', "ngay_nop_thuc_te" datetime, foreign key', $prefix, 1);
        $queries[0]['query'] = $prefix.', CONSTRAINT chk_lich_su_dang_ky_truong_manual CHECK ('.$manual::historyCheck().'))';

        return $queries;
    }

    public static function create(): void
    {
        self::guard();
        foreach (['lan_nop_ho_so_truong' => '2026_10_11_000007_create_lan_nop_ho_so_truong_table.php', 'chi_tiet_lan_nop_truong' => '2026_10_11_000008_create_chi_tiet_lan_nop_truong_table.php'] as $table => $name) {
            $queries = DB::pretend(fn () => (require database_path('migrations/'.$name))->up());
            $alter = array_pop($queries)['query'];
            if (! str_starts_with($alter, 'ALTER TABLE '.$table.' ADD CONSTRAINT')) {
                throw new LogicException('Review C3 table adapter');
            }
            $checks = str_replace('ADD CONSTRAINT', 'CONSTRAINT', substr($alter, strlen('ALTER TABLE '.$table.' ')));
            foreach ($queries as $query) {
                $sql = $query['query'];
                if (str_starts_with($sql, 'create table "'.$table.'"')) {
                    $sql = substr($sql, 0, -1).', '.$checks.')';
                }
                DB::statement($sql, $query['bindings']);
            }
        }
    }
}
