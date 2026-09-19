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
        Schema::create('giay_to_ho_so', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->unsignedBigInteger('ho_so_du_hoc_id');
            $table->unsignedBigInteger('loai_giay_to_id');
            $table->enum('trang_thai', ['NOT_SUBMITTED', 'SUBMITTED', 'NEEDS_SUPPLEMENT', 'PROCESSING', 'COMPLETED', 'NOT_REQUIRED'])->default('NOT_SUBMITTED');
            $table->text('ghi_chu')->nullable();
            $table->dateTime('ngay_nop')->nullable();
            $table->text('noi_dung_yeu_cau_bo_sung')->nullable();
            $table->text('ly_do_khong_yeu_cau')->nullable();
            $table->unsignedBigInteger('nguoi_cap_nhat_id')->nullable();
            $table->string('duong_dan_file', 500)->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique(['ho_so_du_hoc_id', 'loai_giay_to_id'], 'giay_to_ho_so_u1_unique');

            $table->index(['ho_so_du_hoc_id', 'trang_thai'], 'giay_to_ho_so_idx_1');
            $table->index(['loai_giay_to_id'], 'giay_to_ho_so_idx_2');
            $table->index(['nguoi_cap_nhat_id'], 'giay_to_ho_so_idx_3');

            $table->foreign('ho_so_du_hoc_id', 'giay_to_ho_so_ho_so_du_hoc_id_foreign')
                ->references('id')->on('ho_so_du_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('loai_giay_to_id', 'giay_to_ho_so_loai_giay_to_id_foreign')
                ->references('id')->on('loai_giay_to')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nguoi_cap_nhat_id', 'giay_to_ho_so_nguoi_cap_nhat_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE giay_to_ho_so
                ADD CONSTRAINT chk_giay_to_ho_so_bo_sung CHECK (trang_thai <> 'NEEDS_SUPPLEMENT' OR (noi_dung_yeu_cau_bo_sung IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_yeu_cau_bo_sung)) > 0)),
                ADD CONSTRAINT chk_giay_to_ho_so_khong_yeu_cau CHECK (trang_thai <> 'NOT_REQUIRED' OR (ly_do_khong_yeu_cau IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_khong_yeu_cau)) > 0))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('giay_to_ho_so');
    }
};
