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
        Schema::create('truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('ma_truong', 30);
            $table->string('ten_truong', 255);
            $table->string('ten_tieng_han', 255)->nullable();
            $table->string('hinh_anh', 255)->nullable();
            $table->longText('gioi_thieu')->nullable();
            $table->string('dia_chi', 255)->nullable();
            $table->unsignedBigInteger('khu_vuc_id');
            $table->string('website', 2048)->nullable();
            $table->enum('trang_thai', ['NHAP', 'CONG_KHAI', 'AN'])->default('NHAP');
            $table->text('thong_tin_ky_tuc_xa')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_truong');

            $table->index(['khu_vuc_id', 'trang_thai'], 'truong_idx_1');
            $table->index(['ten_truong'], 'truong_idx_2');

            $table->foreign('khu_vuc_id', 'truong_khu_vuc_id_foreign')
                ->references('id')->on('khu_vuc')
                ->onDelete('restrict')->onUpdate('restrict');
        });
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('truong');
    }
};
