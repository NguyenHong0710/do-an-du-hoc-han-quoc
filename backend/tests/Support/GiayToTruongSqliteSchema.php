<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class GiayToTruongSqliteSchema
{
    public static function versions(): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('C2 adapter requires SQLite in memory.');
        }
        $old = require database_path('migrations/2026_10_11_000001_create_phien_ban_giay_to_table.php');
        $new = require database_path('migrations/2026_10_11_000005_extend_phien_ban_giay_to_c2.php');
        $base = DB::pretend(fn () => $old->up());
        $check = array_pop($base)['query'];
        $extra = DB::pretend(fn () => Schema::create('c2_fields', fn (Blueprint $table) => $new::columns($table)));
        $addition = array_shift($extra)['query'];
        $addition = substr($addition, strpos($addition, '(') + 1, -1);
        $split = strpos($addition, ', foreign key');
        if ($split === false || ! str_contains($base[0]['query'], '"giay_to_ho_so_id" integer not null')) {
            throw new LogicException('Review C2 schema adapter.');
        }
        $base[0]['query'] = str_replace('"giay_to_ho_so_id" integer not null', '"giay_to_ho_so_id" integer', $base[0]['query']);
        $base[0]['query'] = preg_replace('/, foreign key/', ', '.substr($addition, 0, $split).', foreign key', $base[0]['query'], 1);
        $checks = str_replace('ADD CONSTRAINT', 'CONSTRAINT', preg_replace('/^\s*ALTER TABLE phien_ban_giay_to\s+/i', '', $check));
        $base[0]['query'] = substr($base[0]['query'], 0, -1).substr($addition, $split).', '.$checks
            .', CONSTRAINT chk_phien_ban_owner CHECK ('.$new::OWNER_CHECK.'))';
        foreach ([...$base, ...$extra] as $query) {
            DB::statement(str_replace('"c2_fields"', '"phien_ban_giay_to"', $query['query']), $query['bindings']);
        }
    }
}
