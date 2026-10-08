<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

class HocSinhSqliteSchema
{
    public static function create(): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('Student test schema is restricted to SQLite :memory:.');
        }

        // Compile the actual migration without executing its MariaDB-only ALTER TABLE.
        $queries = DB::pretend(function () {
            (require database_path('migrations/2026_09_18_000006_create_hoc_sinh_table.php'))->up();
        });
        $alter = array_pop($queries)['query'];
        if (! str_contains($alter, 'ADD CONSTRAINT chk_hoc_sinh_gpa')
            || ! str_contains($alter, 'ADD CONSTRAINT chk_hoc_sinh_topik')
            || ! str_starts_with($queries[0]['query'], 'create table "hoc_sinh"')) {
            throw new LogicException('Student migration changed; review the SQLite CHECK adaptation.');
        }

        // SQLite accepts the same checks inline in CREATE TABLE, not ADD CONSTRAINT.
        $checks = preg_replace('/^\s*ALTER TABLE hoc_sinh\s+/i', '', $alter);
        $checks = str_replace('ADD CONSTRAINT', 'CONSTRAINT', $checks);
        $queries[0]['query'] = substr($queries[0]['query'], 0, -1).', '.$checks.')';
        foreach ($queries as $query) {
            DB::statement($query['query'], $query['bindings']);
        }
        (require database_path('migrations/2026_10_08_000001_add_profile_controls_to_hoc_sinh.php'))->up();
    }
}
