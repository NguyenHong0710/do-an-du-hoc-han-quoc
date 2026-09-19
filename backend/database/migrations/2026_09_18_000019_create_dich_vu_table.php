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
        Schema::create('dich_vu', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('ten_dich_vu', 255);
            $table->string('duong_dan', 191);
            $table->text('tom_tat')->nullable();
            $table->longText('noi_dung');
            $table->string('hinh_anh', 255)->nullable();
            $table->unsignedSmallInteger('thu_tu')->default(0);
            $table->enum('trang_thai', ['NHAP', 'CONG_KHAI', 'AN'])->default('NHAP');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('duong_dan');

            $table->index(['trang_thai', 'thu_tu'], 'dich_vu_idx_1');
        });
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('dich_vu');
    }
};
