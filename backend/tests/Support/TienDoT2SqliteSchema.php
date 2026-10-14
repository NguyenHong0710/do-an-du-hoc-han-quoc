<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

class TienDoT2SqliteSchema
{
    public static function create(): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('T2 tests require SQLite :memory:.');
        }
        $migration = require database_path('migrations/2026_10_12_000002_add_timeline_update_history.php');
        $queries = DB::pretend(fn () => $migration->up());
        $check = array_pop($queries)['query'];
        if ($check !== 'ALTER TABLE lich_su_tien_do_ho_so ADD CONSTRAINT chk_ls_tien_do_t2 CHECK ('.$migration::HISTORY_CHECK.')') {
            throw new LogicException('Review the T2 CHECK adaptation.');
        }
        foreach ($queries as $query) {
            $sql = $query['query'];
            if (str_starts_with($sql, 'create table "lich_su_tien_do_ho_so"')) {
                $sql = substr($sql, 0, -1).', CONSTRAINT chk_ls_tien_do_t2 CHECK ('.$migration::HISTORY_CHECK.'))';
            }
            DB::statement($sql, $query['bindings']);
        }
    }
}
