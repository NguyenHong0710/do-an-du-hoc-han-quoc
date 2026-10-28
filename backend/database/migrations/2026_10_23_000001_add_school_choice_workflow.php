<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    // Additive only: no backfill, fabricated approvals, or rewriting old histories.
    public function up(): void
    {
        $sqlite = DB::connection()->getDriverName() === 'sqlite';
        DB::statement('ALTER TABLE dang_ky_truong ADD COLUMN thu_tu_uu_tien SMALLINT UNSIGNED NULL CHECK (thu_tu_uu_tien IS NULL OR thu_tu_uu_tien > 0)');
        $type = $sqlite ? 'VARCHAR(20)' : "ENUM('NHAP','CHO_DUYET','DA_DUYET','TU_CHOI','DA_BO')";
        DB::statement("ALTER TABLE dang_ky_truong ADD COLUMN trang_thai_phe_duyet $type NULL CHECK (trang_thai_phe_duyet IS NULL OR trang_thai_phe_duyet IN ('NHAP','CHO_DUYET','DA_DUYET','TU_CHOI','DA_BO'))");
        DB::statement('ALTER TABLE dang_ky_truong ADD COLUMN nguoi_xet_duyet_id BIGINT UNSIGNED NULL'.($sqlite ? ' REFERENCES nguoi_dung(id) ON DELETE RESTRICT ON UPDATE RESTRICT' : ''));
        DB::statement('ALTER TABLE dang_ky_truong ADD COLUMN xet_duyet_luc DATETIME NULL');
        $approval = "(trang_thai_phe_duyet IS NULL AND nguoi_xet_duyet_id IS NULL AND xet_duyet_luc IS NULL) OR (trang_thai_phe_duyet IN ('NHAP','CHO_DUYET','DA_BO') AND nguoi_xet_duyet_id IS NULL AND xet_duyet_luc IS NULL) OR (trang_thai_phe_duyet IN ('DA_DUYET','TU_CHOI') AND nguoi_xet_duyet_id IS NOT NULL AND xet_duyet_luc IS NOT NULL AND (trang_thai_phe_duyet <> 'TU_CHOI' OR (phan_hoi_phe_duyet IS NOT NULL AND LENGTH(TRIM(phan_hoi_phe_duyet)) > 0)))";
        $approval = "COALESCE(($approval), 0)";
        DB::statement('ALTER TABLE dang_ky_truong ADD COLUMN phan_hoi_phe_duyet TEXT NULL'.($sqlite ? " CONSTRAINT b02_approval_check CHECK ($approval)" : ''));
        DB::statement('ALTER TABLE dang_ky_truong ADD COLUMN ket_thuc_theo_duoi_luc DATETIME NULL CHECK (ket_thuc_theo_duoi_luc IS NULL OR (ngay_nop IS NOT NULL AND ket_thuc_theo_duoi_luc >= ngay_nop))');
        Schema::table('dang_ky_truong', function (Blueprint $table) use ($sqlite) {
            $table->unique(['ho_so_du_hoc_id', 'thu_tu_uu_tien'], 'b02_priority_unique');
            if (! $sqlite) $table->foreign('nguoi_xet_duyet_id', 'b02_reviewer_fk')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
        });
        if (! $sqlite) DB::statement("ALTER TABLE dang_ky_truong ADD CONSTRAINT b02_approval_check CHECK ($approval)");
        DB::statement('ALTER TABLE ho_so_du_hoc ADD COLUMN gioi_han_truong_dang_nop TINYINT UNSIGNED NOT NULL DEFAULT 1 CHECK (gioi_han_truong_dang_nop IN (1,2))');
        Schema::table('lich_su_tien_do_ho_so', function (Blueprint $table) {
            $table->string('su_kien', 40)->nullable();
            $table->json('chi_tiet_truoc')->nullable();
            $table->json('chi_tiet_sau')->nullable();
        });
    }

    public function down(): void
    {
        // Removing these columns can destroy decisions/ordering and their evidence.
        throw new RuntimeException('Không tự rollback Bước 02. Cần phương án bảo toàn lịch sử được phê duyệt riêng.');
    }
};
