<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Metadata only: never cache permissions, document state or evidence here. */
final class RequestSchema
{
    public static function remember(string $key, callable $read): mixed
    {
        if (!app()->bound('request')) return $read();
        $request = request();
        $connection = DB::connection();
        $key = 'hp.schema.'.spl_object_id($connection->getPdo()).'.'.$connection->getDatabaseName().'.'.$key;
        // The request owns the cache, including negative results. A new request
        // (also in a long-lived worker) always checks its own database metadata.
        if (!$request->attributes->has($key)) $request->attributes->set($key, $read());
        return $request->attributes->get($key);
    }

    public static function hasColumns(string $table, array $columns): bool
    {
        $available = self::remember('columns.'.$table, fn () => array_map('strtolower', Schema::getColumnListing($table)));
        return !array_diff(array_map('strtolower', $columns), $available);
    }

    public static function hasTable(string $table): bool
    {
        return self::remember('table.'.$table, fn () => Schema::hasTable($table));
    }

    public static function hasColumn(string $table, string $column): bool
    {
        return self::hasColumns($table, [$column]);
    }
}
