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
        Schema::create('yeu_cau_tu_van', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            $table->id();
            $table->unsignedBigInteger('nguoi_dung_id')->nullable();
            $table->unsignedBigInteger('nhan_vien_id')->nullable();
            $table->string('ho_ten_lien_he', 150);
            $table->string('email_lien_he', 254)->nullable();
            $table->string('so_dien_thoai_lien_he', 20)->nullable();
            $table->text('noi_dung');
            $table->enum('trang_thai', ['PENDING', 'IN_PROGRESS', 'COMPLETED'])->default('PENDING');
            $table->text('ket_qua_xu_ly')->nullable();
            $table->dateTime('hoan_thanh_luc')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->index(['nhan_vien_id', 'trang_thai', 'created_at'], 'yeu_cau_tu_van_idx_1');
            $table->index(['nguoi_dung_id', 'created_at'], 'yeu_cau_tu_van_idx_2');

            $table->foreign('nguoi_dung_id', 'yeu_cau_tu_van_nguoi_dung_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nhan_vien_id', 'yeu_cau_tu_van_nhan_vien_id_foreign')
                ->references('id')->on('nhan_vien')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE yeu_cau_tu_van
                ADD CONSTRAINT chk_yeu_cau_tu_van_lien_he CHECK ((email_lien_he IS NOT NULL AND CHAR_LENGTH(TRIM(email_lien_he)) > 0) OR (so_dien_thoai_lien_he IS NOT NULL AND CHAR_LENGTH(TRIM(so_dien_thoai_lien_he)) > 0)),
                ADD CONSTRAINT chk_yeu_cau_tu_van_noi_dung CHECK ((ho_ten_lien_he IS NOT NULL AND CHAR_LENGTH(TRIM(ho_ten_lien_he)) > 0) AND (noi_dung IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung)) > 0)),
                ADD CONSTRAINT chk_yeu_cau_tu_van_nhan_vien CHECK (trang_thai = 'PENDING' OR nhan_vien_id IS NOT NULL),
                ADD CONSTRAINT chk_yeu_cau_tu_van_hoan_thanh CHECK ((trang_thai = 'COMPLETED' AND hoan_thanh_luc IS NOT NULL AND (ket_qua_xu_ly IS NOT NULL AND CHAR_LENGTH(TRIM(ket_qua_xu_ly)) > 0)) OR (trang_thai <> 'COMPLETED' AND hoan_thanh_luc IS NULL))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('yeu_cau_tu_van');
    }
};
