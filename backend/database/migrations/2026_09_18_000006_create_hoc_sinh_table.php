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
        Schema::create('hoc_sinh', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            // Email belongs to nguoi_dung; no duplicate email/name columns on the account.
            // Role, date-of-birth and declaration-date validation belong to the backend.

            $table->id();
            $table->unsignedBigInteger('nguoi_dung_id');
            $table->string('ho_ten', 255);
            $table->string('so_dien_thoai', 20)->nullable();
            $table->date('ngay_sinh')->nullable();
            $table->enum('gioi_tinh', ['NAM', 'NU', 'KHAC', 'KHONG_CUNG_CAP'])->nullable();
            $table->string('dia_chi', 255)->nullable();
            $table->string('cccd', 20)->nullable();
            $table->string('nguoi_lien_he', 255)->nullable();
            $table->string('so_dien_thoai_nguoi_lien_he', 20)->nullable();
            $table->string('truong_da_tot_nghiep', 255)->nullable();
            $table->unsignedSmallInteger('nam_tot_nghiep')->nullable();
            $table->decimal('diem_trung_binh', 5, 2)->nullable();
            $table->decimal('thang_diem_gpa', 5, 2)->nullable();
            $table->string('trinh_do_tieng_han', 255)->nullable();
            $table->unsignedTinyInteger('trinh_do_topik')->nullable();
            $table->unsignedSmallInteger('khoang_trong_hoc_tap')->nullable();
            $table->date('thoi_diem_khai_bao')->nullable();
            $table->unsignedBigInteger('he_du_hoc_mong_muon_id')->nullable();
            $table->unsignedBigInteger('nganh_mong_muon_id')->nullable();
            $table->unsignedBigInteger('khu_vuc_mong_muon_id')->nullable();
            $table->text('ghi_chu_nguyen_vong')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('nguoi_dung_id');
            $table->unique('cccd');

            $table->index(['he_du_hoc_mong_muon_id'], 'hoc_sinh_idx_1');
            $table->index(['nganh_mong_muon_id'], 'hoc_sinh_idx_2');
            $table->index(['khu_vuc_mong_muon_id'], 'hoc_sinh_idx_3');

            $table->foreign('nguoi_dung_id', 'hoc_sinh_nguoi_dung_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('he_du_hoc_mong_muon_id', 'hoc_sinh_he_du_hoc_mong_muon_id_foreign')
                ->references('id')->on('he_du_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nganh_mong_muon_id', 'hoc_sinh_nganh_mong_muon_id_foreign')
                ->references('id')->on('nganh_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('khu_vuc_mong_muon_id', 'hoc_sinh_khu_vuc_mong_muon_id_foreign')
                ->references('id')->on('khu_vuc')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE hoc_sinh
                ADD CONSTRAINT chk_hoc_sinh_gpa CHECK ((diem_trung_binh IS NULL AND thang_diem_gpa IS NULL) OR (diem_trung_binh IS NOT NULL AND thang_diem_gpa IS NOT NULL AND thang_diem_gpa > 0 AND thang_diem_gpa <= 100 AND diem_trung_binh >= 0 AND diem_trung_binh <= thang_diem_gpa)),
                ADD CONSTRAINT chk_hoc_sinh_topik CHECK (trinh_do_topik IS NULL OR trinh_do_topik BETWEEN 0 AND 6)
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('hoc_sinh');
    }
};
