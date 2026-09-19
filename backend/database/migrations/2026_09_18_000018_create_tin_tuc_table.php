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
        Schema::create('tin_tuc', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->unsignedBigInteger('danh_muc_tin_id');
            $table->unsignedBigInteger('nguoi_tao_id');
            $table->string('tieu_de', 255);
            $table->string('duong_dan', 191);
            $table->text('tom_tat')->nullable();
            $table->longText('noi_dung');
            $table->string('anh_dai_dien', 255)->nullable();
            $table->enum('trang_thai', ['NHAP', 'CONG_KHAI', 'AN'])->default('NHAP');
            $table->dateTime('xuat_ban_luc')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique('duong_dan');

            $table->index(['danh_muc_tin_id', 'trang_thai', 'xuat_ban_luc'], 'tin_tuc_idx_1');
            $table->index(['nguoi_tao_id'], 'tin_tuc_idx_2');

            $table->foreign('danh_muc_tin_id', 'tin_tuc_danh_muc_tin_id_foreign')
                ->references('id')->on('danh_muc_tin')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nguoi_tao_id', 'tin_tuc_nguoi_tao_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE tin_tuc
                ADD CONSTRAINT chk_tin_tuc_xuat_ban CHECK (trang_thai <> 'CONG_KHAI' OR xuat_ban_luc IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('tin_tuc');
    }
};
