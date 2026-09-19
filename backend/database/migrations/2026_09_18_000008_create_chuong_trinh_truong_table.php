<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stage 3C: docs/THIET_KE_CO_SO_DU_LIEU.md is the schema source of truth.
     * DATETIME defaults are explicit; updated_at is maintained by the backend.
     */
    public function up(): void
    {
        Schema::create('chuong_trinh_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            // U1 allows repeated NULL nganh_hoc_id in MariaDB. The backend must lock
            // the school and check duplicates, including NULL, on every write/import.

            $table->id();
            $table->string('ma_chuong_trinh', 50);
            $table->string('ten_chuong_trinh', 255);
            $table->unsignedBigInteger('truong_id');
            $table->unsignedBigInteger('he_du_hoc_id');
            $table->unsignedBigInteger('nganh_hoc_id')->nullable();
            $table->unsignedSmallInteger('nam_tuyen_sinh');
            $table->unsignedTinyInteger('thang_nhap_hoc');
            $table->decimal('gpa_toi_thieu', 5, 2)->nullable();
            $table->decimal('thang_diem_gpa', 5, 2)->nullable();
            $table->unsignedTinyInteger('topik_toi_thieu')->nullable();
            $table->unsignedSmallInteger('nam_tot_nghiep_tu')->nullable();
            $table->unsignedSmallInteger('nam_tot_nghiep_den')->nullable();
            $table->unsignedSmallInteger('khoang_trong_toi_da')->nullable();
            $table->decimal('hoc_phi', 15, 2)->nullable();
            $table->char('don_vi_tien', 3)->nullable();
            $table->enum('chu_ky_hoc_phi', ['KHOA_HOC', 'HOC_KY', 'NAM'])->nullable();
            $table->text('thong_tin_hoc_bong')->nullable();
            $table->date('ngay_mo_don')->nullable();
            $table->date('han_nop_ho_so')->nullable();
            $table->text('dieu_kien_khac')->nullable();
            $table->boolean('da_xac_minh_day_du')->default(false);
            $table->boolean('can_danh_gia_thu_cong')->default(true);
            $table->string('nguon_du_lieu', 2048)->nullable();
            $table->date('ngay_xac_minh')->nullable();
            $table->enum('trang_thai', ['NHAP', 'CONG_KHAI', 'AN'])->default('NHAP');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_chuong_trinh');

            $table->unique(['truong_id', 'he_du_hoc_id', 'nganh_hoc_id', 'nam_tuyen_sinh', 'thang_nhap_hoc'], 'chuong_trinh_truong_u1_unique');

            $table->index(['he_du_hoc_id', 'nganh_hoc_id'], 'chuong_trinh_truong_idx_1');
            $table->index(['trang_thai', 'nam_tuyen_sinh', 'thang_nhap_hoc'], 'chuong_trinh_truong_idx_2');
            $table->index(['nganh_hoc_id'], 'chuong_trinh_truong_idx_3');

            $table->foreign('truong_id', 'chuong_trinh_truong_truong_id_foreign')
                ->references('id')->on('truong')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('he_du_hoc_id', 'chuong_trinh_truong_he_du_hoc_id_foreign')
                ->references('id')->on('he_du_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nganh_hoc_id', 'chuong_trinh_truong_nganh_hoc_id_foreign')
                ->references('id')->on('nganh_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE chuong_trinh_truong
                ADD CONSTRAINT chk_chuong_trinh_truong_gpa CHECK ((gpa_toi_thieu IS NULL AND thang_diem_gpa IS NULL) OR (gpa_toi_thieu IS NOT NULL AND thang_diem_gpa IS NOT NULL AND thang_diem_gpa > 0 AND thang_diem_gpa <= 100 AND gpa_toi_thieu >= 0 AND gpa_toi_thieu <= thang_diem_gpa)),
                ADD CONSTRAINT chk_chuong_trinh_truong_topik CHECK (topik_toi_thieu IS NULL OR topik_toi_thieu BETWEEN 0 AND 6),
                ADD CONSTRAINT chk_chuong_trinh_truong_ky CHECK (nam_tuyen_sinh BETWEEN 1900 AND 9999 AND thang_nhap_hoc BETWEEN 1 AND 12),
                ADD CONSTRAINT chk_chuong_trinh_truong_nam_tot_nghiep CHECK ((nam_tot_nghiep_tu IS NULL OR nam_tot_nghiep_tu BETWEEN 1900 AND 9999) AND (nam_tot_nghiep_den IS NULL OR nam_tot_nghiep_den BETWEEN 1900 AND 9999) AND (nam_tot_nghiep_tu IS NULL OR nam_tot_nghiep_den IS NULL OR nam_tot_nghiep_tu <= nam_tot_nghiep_den)),
                ADD CONSTRAINT chk_chuong_trinh_truong_ngay_nop CHECK (ngay_mo_don IS NULL OR han_nop_ho_so IS NULL OR ngay_mo_don <= han_nop_ho_so),
                ADD CONSTRAINT chk_chuong_trinh_truong_hoc_phi CHECK ((hoc_phi IS NULL AND don_vi_tien IS NULL AND chu_ky_hoc_phi IS NULL) OR (hoc_phi IS NOT NULL AND don_vi_tien IS NOT NULL AND chu_ky_hoc_phi IS NOT NULL AND hoc_phi >= 0)),
                ADD CONSTRAINT chk_chuong_trinh_truong_da_xac_minh_day_du CHECK (da_xac_minh_day_du IN (0, 1)),
                ADD CONSTRAINT chk_chuong_trinh_truong_can_danh_gia_thu_cong CHECK (can_danh_gia_thu_cong IN (0, 1))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('chuong_trinh_truong');
    }
};
