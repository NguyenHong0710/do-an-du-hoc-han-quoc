<?php

namespace Tests\Support;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use LogicException;

class GiayToSqliteSchema
{
    public static function create(bool $school = false): void
    {
        if (config('app.env') !== 'testing' || DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new LogicException('C1 schema adapter requires SQLite in memory.');
        }
        $old = require database_path('migrations/2026_09_18_000012_create_giay_to_ho_so_table.php');
        $new = require database_path('migrations/2026_10_11_000003_extend_giay_to_ho_so_c1.php');
        $base = DB::pretend(fn () => $old->up());
        $check = array_pop($base)['query'];
        $extra = DB::pretend(fn () => Schema::create('c1_fields', fn (Blueprint $table) => $new::columns($table)));
        $addition = array_shift($extra)['query'];
        $addition = substr($addition, strpos($addition, '(') + 1, -1);
        $split = strpos($addition, ', foreign key');
        if ($split === false || ! str_contains($base[0]['query'], ', foreign key')) {
            throw new LogicException('Review C1 SQLite adaptation against migrations.');
        }
        $base[0]['query'] = preg_replace('/, foreign key/', ', '.substr($addition, 0, $split).', foreign key', $base[0]['query'], 1);
        $checks = str_replace('ADD CONSTRAINT', 'CONSTRAINT', preg_replace('/^\s*ALTER TABLE giay_to_ho_so\s+/i', '', $check));
        $base[0]['query'] = substr($base[0]['query'], 0, -1).substr($addition, $split).', '.$checks
            .', CONSTRAINT chk_giay_to_ban_giay CHECK ('.$new::PAPER_CHECK.'))';
        // SQLite allows forward references; all composite FKs and CHECKs are retained.
        foreach ([...$base, ...$extra] as $query) {
            DB::statement(str_replace('"c1_fields"', '"giay_to_ho_so"', $query['query']), $query['bindings']);
        }
        // Current document rows reference phien_ban_hien_tai_id; paths belong to versions only.
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => $table->dropColumn('duong_dan_file'));
        if ($school) {
            TruongSqliteSchema::createCheckedTable('yeu_cau_giay_to_truong', '2026_10_11_000004_create_yeu_cau_giay_to_truong_table.php');
            GiayToTruongSqliteSchema::versions();
            TruongSqliteSchema::createCheckedTable('lich_su_yeu_cau_giay_to', '2026_10_11_000006_create_lich_su_yeu_cau_giay_to_table.php');
        } else {
            TruongSqliteSchema::createCheckedTable('phien_ban_giay_to', '2026_10_11_000001_create_phien_ban_giay_to_table.php');
        }
        TruongSqliteSchema::createCheckedTable('lich_su_giay_to', '2026_10_11_000002_create_lich_su_giay_to_table.php');
    }
}
