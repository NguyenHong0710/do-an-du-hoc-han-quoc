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
        Schema::create('nhan_vien', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->unsignedBigInteger('nguoi_dung_id');
            $table->string('ho_ten', 255);
            $table->string('so_dien_thoai', 20)->nullable();
            $table->string('ma_nhan_vien', 30);
            $table->date('ngay_vao_lam')->nullable();
            $table->enum('trang_thai', ['DANG_LAM', 'NGHI_LAM'])->default('DANG_LAM');
            $table->text('ghi_chu')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('nguoi_dung_id');
            $table->unique('ma_nhan_vien');

            $table->foreign('nguoi_dung_id', 'nhan_vien_nguoi_dung_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('nhan_vien');
    }
};
