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
        Schema::create('giai_doan_ho_so', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            // APPROVED STAGE 3C EXCEPTION: do not add CHECK (giai_doan_cha_id <> id).
            // MariaDB 10.4 forbids AUTO_INCREMENT columns in CHECK expressions.
            // The backend must reject self-parenting and cycles in a later stage.
            // Keep the nullable self-FK and CHECK (thu_tu > 0) exactly as designed.

            $table->id();
            $table->string('ma_giai_doan', 50);
            $table->string('ten_giai_doan', 150);
            $table->unsignedBigInteger('giai_doan_cha_id')->nullable();
            $table->unsignedSmallInteger('thu_tu');
            $table->enum('cach_xac_dinh', ['THU_CONG', 'TU_GIAY_TO', 'TU_BUOC_CON']);
            $table->text('mo_ta')->nullable();
            $table->enum('trang_thai', ['HOAT_DONG', 'NGUNG_HOAT_DONG'])->default('HOAT_DONG');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_giai_doan');

            $table->index(['giai_doan_cha_id', 'thu_tu'], 'giai_doan_ho_so_idx_1');

            $table->foreign('giai_doan_cha_id', 'giai_doan_ho_so_giai_doan_cha_id_foreign')
                ->references('id')->on('giai_doan_ho_so')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE giai_doan_ho_so
                ADD CONSTRAINT chk_giai_doan_ho_so_thu_tu CHECK (thu_tu > 0)
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('giai_doan_ho_so');
    }
};
