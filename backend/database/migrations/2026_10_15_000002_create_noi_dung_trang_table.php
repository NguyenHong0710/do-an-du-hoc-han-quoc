<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('noi_dung_trang', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('ma_trang', 30);
            $table->string('tieu_de', 255);
            $table->text('tom_tat')->nullable();
            $table->longText('noi_dung');
            $table->enum('trang_thai', ['CONG_KHAI', 'AN'])->default('AN');
            $table->unsignedBigInteger('nguoi_cap_nhat_id')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('ma_trang');
            $table->foreign('nguoi_cap_nhat_id', 'noi_dung_trang_nguoi_cap_nhat_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('noi_dung_trang');
    }
};
