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
        Schema::create('banner', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->string('tieu_de', 255);
            $table->string('hinh_anh', 255);
            $table->string('lien_ket', 2048)->nullable();
            $table->string('vi_tri', 50);
            $table->unsignedSmallInteger('thu_tu')->default(0);
            $table->dateTime('hien_thi_tu')->nullable();
            $table->dateTime('hien_thi_den')->nullable();
            $table->enum('trang_thai', ['HIEN', 'AN'])->default('AN');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['vi_tri', 'trang_thai', 'thu_tu'], 'banner_idx_1');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE banner
                ADD CONSTRAINT chk_banner_hien_thi CHECK (hien_thi_tu IS NULL OR hien_thi_den IS NULL OR hien_thi_tu <= hien_thi_den)
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('banner');
    }
};
