<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use LogicException;

class TruongSqliteSchema
{
    public static function createCheckedTable(string $table, string $migration, bool $finalProgram = false, bool $finalHistory = false, bool $submissionHistory = false): void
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
        if ($finalProgram) {
            $contract = require database_path('migrations/2026_10_05_000002_contract_chuong_trinh_nganh_and_hoc_phi.php');
            $queries[0]['query'] = str_replace(['"nganh_hoc_id" integer, ', ', foreign key("nganh_hoc_id") references "nganh_hoc"("id") on delete restrict on update restrict', '"hoc_phi" numeric, '],
                ['', '', '"hoc_phi_tu" numeric, "hoc_phi_den" numeric, '], $queries[0]['query']);
            $queries[0]['query'] = preg_replace('/CONSTRAINT chk_chuong_trinh_truong_hoc_phi CHECK .*?(?=,\s*CONSTRAINT)/s',
                'CONSTRAINT chk_chuong_trinh_truong_hoc_phi_khoang CHECK ('.$contract::FEE_CHECK.')', $queries[0]['query']);
            $queries = array_filter($queries, fn ($q) => ! str_contains($q['query'], 'chuong_trinh_truong_idx_3'));
            foreach ($queries as &$query) {
                $query['query'] = str_replace(['"chuong_trinh_truong_u1_unique"', '"chuong_trinh_truong_idx_1"', ', "nganh_hoc_id"'],
                    ['"chuong_trinh_truong_ky_unique"', '"chuong_trinh_truong_he_idx"', ''], $query['query']);
            }
            unset($query);
        }
        if ($finalHistory) {
            $expansion = require database_path('migrations/2026_10_09_000003_expand_lich_su_dang_ky_truong_b2.php');
            $query = $queries[0]['query'];
            $position = strpos($query, ', CONSTRAINT chk_lich_su_dang_ky_truong_b1 CHECK');
            if ($table !== 'lich_su_dang_ky_truong' || $position === false) {
                throw new LogicException('Review the B2 history CHECK adaptation.');
            }
            $prefix = str_replace("'TAO', 'RUT'", "'TAO', 'RUT', 'CAP_NHAT_KET_QUA'", substr($query, 0, $position));
            $prefix = preg_replace('/, foreign key/', ', "ngay_phong_van" datetime, "ngay_ket_qua" datetime, "noi_dung_ket_qua" text, foreign key', $prefix, 1);
            $queries[0]['query'] = $prefix.', CONSTRAINT chk_lich_su_dang_ky_truong_b2 CHECK ('.$expansion::HISTORY_CHECK.'))';
        }
        if ($submissionHistory) {
            $queries = NopTruongSqliteSchema::history($queries);
        }
        if ($table === 'tin_tuc') {
            foreach ($queries as &$query) $query['query'] = str_replace(['"danh_muc_tin_id" integer not null, ', ', foreign key("danh_muc_tin_id") references "danh_muc_tin"("id") on delete restrict on update restrict', '"danh_muc_tin_id", '], '', $query['query']);
            unset($query);
        }
        foreach ($queries as $query) {
            DB::statement($query['query'], $query['bindings']);
        }
        if ($finalProgram) {
            $expand = require database_path('migrations/2026_10_05_000001_expand_chuong_trinh_nganh_and_hoc_phi.php');
            foreach (DB::pretend(fn () => $expand->up()) as $query) {
                if (str_starts_with($query['query'], 'create ') && str_contains($query['query'], 'chuong_trinh_nganh')) {
                    DB::statement($query['query'], $query['bindings']);
                }
            }
        }
    }
}
