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
        Schema::create('ghi_chu_ho_so', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->unsignedBigInteger('ho_so_du_hoc_id');
            $table->unsignedBigInteger('nguoi_tao_id');
            $table->text('noi_dung');
            $table->boolean('cho_hoc_sinh_xem')->default(false);
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['ho_so_du_hoc_id', 'created_at'], 'ghi_chu_ho_so_idx_1');
            $table->index(['nguoi_tao_id'], 'ghi_chu_ho_so_idx_2');

            $table->foreign('ho_so_du_hoc_id', 'ghi_chu_ho_so_ho_so_du_hoc_id_foreign')
                ->references('id')->on('ho_so_du_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nguoi_tao_id', 'ghi_chu_ho_so_nguoi_tao_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE ghi_chu_ho_so
                ADD CONSTRAINT chk_ghi_chu_ho_so_cho_hoc_sinh_xem CHECK (cho_hoc_sinh_xem IN (0, 1))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('ghi_chu_ho_so');
    }
};
