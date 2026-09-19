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
        Schema::create('thong_bao', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->unsignedBigInteger('nguoi_nhan_id');
            $table->string('tieu_de', 255);
            $table->text('noi_dung');
            $table->boolean('da_doc')->default(false);
            $table->unsignedBigInteger('ho_so_du_hoc_id')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['nguoi_nhan_id', 'da_doc', 'created_at'], 'thong_bao_idx_1');
            $table->index(['ho_so_du_hoc_id'], 'thong_bao_idx_2');

            $table->foreign('nguoi_nhan_id', 'thong_bao_nguoi_nhan_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('ho_so_du_hoc_id', 'thong_bao_ho_so_du_hoc_id_foreign')
                ->references('id')->on('ho_so_du_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE thong_bao
                ADD CONSTRAINT chk_thong_bao_da_doc CHECK (da_doc IN (0, 1))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('thong_bao');
    }
};
