<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stage 3C: docs/THIET_KE_CO_SO_DU_LIEU.md is the schema source of truth.
     * DATETIME defaults are explicit; updated_at is maintained by the backend.
     */
    public function up(): void
    {
        Schema::create('nganh_hoc', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('ma_nganh', 30);
            $table->string('ten_nganh', 150);
            $table->text('mo_ta')->nullable();
            $table->enum('trang_thai', ['HOAT_DONG', 'NGUNG_HOAT_DONG'])->default('HOAT_DONG');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_nganh');

            $table->index(['ten_nganh'], 'nganh_hoc_idx_1');
        });
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('nganh_hoc');
    }
};
