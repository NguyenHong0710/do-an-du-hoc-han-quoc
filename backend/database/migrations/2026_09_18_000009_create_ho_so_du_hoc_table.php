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
        Schema::create('ho_so_du_hoc', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            // hoc_sinh_id is deliberately NOT UNIQUE: one student may have many files.
            // School/system/major/intake are derived from chuong_trinh_truong_id.

            $table->id();
            $table->string('ma_ho_so', 30);
            $table->unsignedBigInteger('hoc_sinh_id');
            $table->unsignedBigInteger('chuong_trinh_truong_id')->nullable();
            $table->unsignedBigInteger('nhan_vien_id')->nullable();
            $table->date('ngay_bat_dau');
            $table->enum('trang_thai', ['DANG_XU_LY', 'TAM_DUNG', 'DA_DONG', 'DA_HUY'])->default('DANG_XU_LY');
            $table->text('ghi_chu')->nullable();
            $table->dateTime('chot_giay_to_luc')->nullable();
            $table->unsignedBigInteger('nguoi_chot_giay_to_id')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_ho_so');

            $table->index(['hoc_sinh_id', 'created_at'], 'ho_so_du_hoc_idx_1');
            $table->index(['nhan_vien_id', 'trang_thai'], 'ho_so_du_hoc_idx_2');
            $table->index(['chuong_trinh_truong_id'], 'ho_so_du_hoc_idx_3');
            $table->index(['nguoi_chot_giay_to_id'], 'ho_so_du_hoc_idx_4');

            $table->foreign('hoc_sinh_id', 'ho_so_du_hoc_hoc_sinh_id_foreign')
                ->references('id')->on('hoc_sinh')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('chuong_trinh_truong_id', 'ho_so_du_hoc_chuong_trinh_truong_id_foreign')
                ->references('id')->on('chuong_trinh_truong')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nhan_vien_id', 'ho_so_du_hoc_nhan_vien_id_foreign')
                ->references('id')->on('nhan_vien')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nguoi_chot_giay_to_id', 'ho_so_du_hoc_nguoi_chot_giay_to_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE ho_so_du_hoc
                ADD CONSTRAINT chk_ho_so_du_hoc_chot_giay_to CHECK ((chot_giay_to_luc IS NULL AND nguoi_chot_giay_to_id IS NULL) OR (chot_giay_to_luc IS NOT NULL AND nguoi_chot_giay_to_id IS NOT NULL))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('ho_so_du_hoc');
    }
};
