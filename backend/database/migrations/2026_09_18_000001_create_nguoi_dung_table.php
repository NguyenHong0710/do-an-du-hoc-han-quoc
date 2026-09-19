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
        Schema::create('nguoi_dung', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('email', 254);
            $table->string('password', 255);
            $table->enum('role', ['ADMIN', 'STAFF', 'STUDENT'])->default('STUDENT');
            $table->enum('trang_thai', ['HOAT_DONG', 'BI_KHOA'])->default('HOAT_DONG');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('email');

            $table->index(['role', 'trang_thai'], 'nguoi_dung_idx_1');
        });
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('nguoi_dung');
    }
};
