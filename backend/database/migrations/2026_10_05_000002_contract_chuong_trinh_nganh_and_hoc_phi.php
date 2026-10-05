<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public const FEE_CHECK = '(hoc_phi_tu IS NULL AND hoc_phi_den IS NULL AND don_vi_tien IS NULL AND chu_ky_hoc_phi IS NULL) OR ((hoc_phi_tu IS NOT NULL OR hoc_phi_den IS NOT NULL) AND don_vi_tien IS NOT NULL AND chu_ky_hoc_phi IS NOT NULL AND (hoc_phi_tu IS NULL OR hoc_phi_tu >= 0) AND (hoc_phi_den IS NULL OR hoc_phi_den >= 0) AND (hoc_phi_tu IS NULL OR hoc_phi_den IS NULL OR hoc_phi_tu <= hoc_phi_den))';

    public function validateBackfill(): void
    {
        if (DB::table('chuong_trinh_truong')->select('truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc')
            ->groupBy('truong_id', 'he_du_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Trùng tổ hợp chương trình; dừng trước DDL.');
        }
        $count = 0;
        foreach (DB::table('chuong_trinh_truong')->get() as $row) {
            if ($row->hoc_phi != $row->hoc_phi_tu || $row->hoc_phi != $row->hoc_phi_den
                || ($row->hoc_phi === null) !== ($row->hoc_phi_tu === null) || ($row->hoc_phi === null) !== ($row->hoc_phi_den === null)) {
                throw new RuntimeException('Học phí backfill không khớp.');
            }
            if ($row->nganh_hoc_id !== null) {
                $count++;
                if (! DB::table('chuong_trinh_nganh')->where('chuong_trinh_truong_id', $row->id)->where('nganh_hoc_id', $row->nganh_hoc_id)->exists()) {
                    throw new RuntimeException('Thiếu liên kết ngành backfill.');
                }
            }
        }
        if ($count !== DB::table('chuong_trinh_nganh')->count()) {
            throw new RuntimeException('Số liên kết ngành không khớp backfill.');
        }
    }

    public function up(): void
    {
        $this->validateBackfill();
        // One ALTER keeps FK-supporting indexes in place until their replacements exist.
        DB::statement('ALTER TABLE chuong_trinh_truong
            ADD UNIQUE KEY chuong_trinh_truong_ky_unique (truong_id, he_du_hoc_id, nam_tuyen_sinh, thang_nhap_hoc),
            ADD INDEX chuong_trinh_truong_he_idx (he_du_hoc_id),
            DROP FOREIGN KEY chuong_trinh_truong_nganh_hoc_id_foreign,
            DROP INDEX chuong_trinh_truong_u1_unique,
            DROP INDEX chuong_trinh_truong_idx_1,
            DROP INDEX chuong_trinh_truong_idx_3,
            DROP CONSTRAINT chk_chuong_trinh_truong_hoc_phi,
            DROP COLUMN nganh_hoc_id,
            DROP COLUMN hoc_phi,
            ADD CONSTRAINT chk_chuong_trinh_truong_hoc_phi_khoang CHECK ('.self::FEE_CHECK.')');
    }

    public function validateRollback(): void
    {
        if (DB::table('chuong_trinh_nganh')->select('chuong_trinh_truong_id')->groupBy('chuong_trinh_truong_id')->havingRaw('COUNT(*) > 1')->exists()) {
            throw new RuntimeException('Không thể rollback: chương trình có nhiều ngành.');
        }
        foreach (DB::table('chuong_trinh_truong')->get() as $row) {
            if (($row->hoc_phi_tu === null) !== ($row->hoc_phi_den === null) || $row->hoc_phi_tu != $row->hoc_phi_den) {
                throw new RuntimeException('Không thể rollback: học phí khoảng hoặc chỉ có một đầu.');
            }
            $hasFee = $row->hoc_phi_tu !== null;
            if ($hasFee !== ($row->don_vi_tien !== null) || $hasFee !== ($row->chu_ky_hoc_phi !== null)) {
                throw new RuntimeException('Không thể rollback: tiền tệ/chu kỳ không tương thích schema cũ.');
            }
        }
    }

    public function down(): void
    {
        // Stop writers first; reject lossy conversion before any DDL.
        $this->validateRollback();
        DB::statement('ALTER TABLE chuong_trinh_truong ADD COLUMN nganh_hoc_id BIGINT UNSIGNED NULL, ADD COLUMN hoc_phi DECIMAL(15,2) NULL');
        DB::statement('UPDATE chuong_trinh_truong c LEFT JOIN chuong_trinh_nganh n ON n.chuong_trinh_truong_id = c.id SET c.nganh_hoc_id = n.nganh_hoc_id, c.hoc_phi = c.hoc_phi_tu');
        DB::statement('ALTER TABLE chuong_trinh_truong
            ADD UNIQUE KEY chuong_trinh_truong_u1_unique (truong_id, he_du_hoc_id, nganh_hoc_id, nam_tuyen_sinh, thang_nhap_hoc),
            ADD INDEX chuong_trinh_truong_idx_1 (he_du_hoc_id, nganh_hoc_id),
            ADD INDEX chuong_trinh_truong_idx_3 (nganh_hoc_id),
            ADD CONSTRAINT chuong_trinh_truong_nganh_hoc_id_foreign FOREIGN KEY (nganh_hoc_id) REFERENCES nganh_hoc(id) ON DELETE RESTRICT ON UPDATE RESTRICT,
            ADD CONSTRAINT chk_chuong_trinh_truong_hoc_phi CHECK ((hoc_phi IS NULL AND don_vi_tien IS NULL AND chu_ky_hoc_phi IS NULL) OR (hoc_phi IS NOT NULL AND don_vi_tien IS NOT NULL AND chu_ky_hoc_phi IS NOT NULL AND hoc_phi >= 0)),
            DROP INDEX chuong_trinh_truong_ky_unique,
            DROP INDEX chuong_trinh_truong_he_idx,
            DROP CONSTRAINT chk_chuong_trinh_truong_hoc_phi_khoang');
    }
};
