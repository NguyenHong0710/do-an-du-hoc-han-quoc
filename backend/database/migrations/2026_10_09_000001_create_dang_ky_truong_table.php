<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('dang_ky_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('ho_so_du_hoc_id');
            $table->unsignedBigInteger('chuong_trinh_truong_id');
            $table->enum('trang_thai', ['CHUAN_BI', 'DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT', 'RUT'])->default('CHUAN_BI');
            foreach (['ngay_nop', 'ngay_phong_van', 'ngay_ket_qua', 'ngay_rut'] as $column) {
                $table->dateTime($column)->nullable();
            }
            foreach (['noi_dung_ket_qua', 'ly_do_rut', 'ghi_chu'] as $column) {
                $table->text($column)->nullable();
            }
            $table->dateTime('chot_giay_to_luc')->nullable();
            $table->unsignedBigInteger('nguoi_chot_giay_to_id')->nullable();
            $table->unsignedBigInteger('nguoi_tao_id');
            $table->unsignedBigInteger('nguoi_cap_nhat_id');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();
            $table->unique(['ho_so_du_hoc_id', 'chuong_trinh_truong_id'], 'dang_ky_truong_ho_so_chuong_trinh_unique');
            $table->index(['ho_so_du_hoc_id', 'trang_thai']);
            $table->index(['chuong_trinh_truong_id', 'trang_thai']);
            $table->foreign('ho_so_du_hoc_id')->references('id')->on('ho_so_du_hoc')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('chuong_trinh_truong_id')->references('id')->on('chuong_trinh_truong')->restrictOnDelete()->restrictOnUpdate();
            foreach (['nguoi_chot_giay_to_id', 'nguoi_tao_id', 'nguoi_cap_nhat_id'] as $column) {
                $table->index($column);
                $table->foreign($column)->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
            }
        });
        DB::statement(<<<'SQL'
            ALTER TABLE dang_ky_truong
                ADD CONSTRAINT chk_dang_ky_truong_chot CHECK ((chot_giay_to_luc IS NULL AND nguoi_chot_giay_to_id IS NULL) OR (chot_giay_to_luc IS NOT NULL AND nguoi_chot_giay_to_id IS NOT NULL)),
                ADD CONSTRAINT chk_dang_ky_truong_nop CHECK (trang_thai NOT IN ('DA_NOP','CHO_PHONG_VAN','DAU','TRUOT') OR ngay_nop IS NOT NULL),
                ADD CONSTRAINT chk_dang_ky_truong_ket_qua CHECK (trang_thai NOT IN ('DAU','TRUOT') OR ngay_ket_qua IS NOT NULL),
                ADD CONSTRAINT chk_dang_ky_truong_rut CHECK (trang_thai <> 'RUT' OR (ngay_rut IS NOT NULL AND ly_do_rut IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_rut)) > 0)),
                ADD CONSTRAINT chk_dang_ky_truong_thu_tu_ngay CHECK ((ngay_nop IS NULL OR ngay_ket_qua IS NULL OR ngay_nop <= ngay_ket_qua) AND (ngay_nop IS NULL OR ngay_rut IS NULL OR ngay_nop <= ngay_rut))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('dang_ky_truong');
    }
};
