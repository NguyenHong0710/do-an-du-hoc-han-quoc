<?php
namespace Tests\Support;

use Illuminate\Support\Facades\DB;

class Buoc04CorrectionSqliteSchema
{
    public static function apply(): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new \LogicException('Only isolated SQLite RAM may use this CHECK adapter.');
        }
        $sql = DB::table('sqlite_master')->where('type','table')->where('name','lich_su_dang_ky_truong')->value('sql');
        $position = strpos($sql, ', CONSTRAINT chk_lich_su_dang_ky_truong_manual CHECK');
        if ($position === false) throw new \LogicException('Unexpected history schema.');
        $migration = require database_path('migrations/2026_10_28_000001_allow_school_registration_corrections.php');
        $new = str_replace('"lich_su_dang_ky_truong"', '"b04_history_test"', substr($sql, 0, $position))
            .', CONSTRAINT chk_lich_su_dang_ky_truong_correction CHECK ('.$migration::historyCheck().'))';
        $indexes = DB::table('sqlite_master')->where('type','index')->where('tbl_name','lich_su_dang_ky_truong')->whereNotNull('sql')->pluck('sql');
        DB::transaction(function () use ($new, $indexes) {
            DB::statement($new);
            DB::statement('INSERT INTO b04_history_test SELECT * FROM lich_su_dang_ky_truong');
            DB::statement('DROP TABLE lich_su_dang_ky_truong');
            DB::statement('ALTER TABLE b04_history_test RENAME TO lich_su_dang_ky_truong');
            foreach ($indexes as $index) DB::statement($index);
        });
    }
}
