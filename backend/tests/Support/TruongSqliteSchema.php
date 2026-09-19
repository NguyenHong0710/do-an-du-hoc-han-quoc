<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

class TruongSqliteSchema
{
    public static function createCheckedTable(string $table, string $migration): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('This helper only supports SQLite in-memory tests.');
        }
        $queries = DB::pretend(fn () => (require database_path('migrations/'.$migration))->up());
        $alter = array_pop($queries)['query'];
        if (! str_starts_with(ltrim($alter), 'ALTER TABLE '.$table)
            || ! str_starts_with($queries[0]['query'], 'create table "'.$table.'"')
            || ! str_contains($alter, 'ADD CONSTRAINT')) {
            throw new LogicException('Migration changed; review the SQLite CHECK adaptation.');
        }
        // Preserve real columns/FKs/indexes/checks; SQLite needs CHECK in CREATE TABLE.
        $checks = preg_replace('/^\s*ALTER TABLE '.preg_quote($table, '/').'\s+/i', '', $alter);
        $queries[0]['query'] = substr($queries[0]['query'], 0, -1).', '.str_replace('ADD CONSTRAINT', 'CONSTRAINT', $checks).')';
        foreach ($queries as $query) {
            DB::statement($query['query'], $query['bindings']);
        }
    }
}
