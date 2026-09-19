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
        Schema::create('loai_giay_to', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('ma_loai', 50);
            $table->string('ten_loai', 150);
            $table->text('mo_ta')->nullable();
            $table->unsignedSmallInteger('thu_tu')->default(0);
            $table->enum('trang_thai', ['HOAT_DONG', 'NGUNG_HOAT_DONG'])->default('HOAT_DONG');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_loai');
        });
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('loai_giay_to');
    }
};
