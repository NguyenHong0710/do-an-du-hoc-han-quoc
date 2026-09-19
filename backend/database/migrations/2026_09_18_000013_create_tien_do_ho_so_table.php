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
        Schema::create('tien_do_ho_so', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');

            // Computed stages store NULL status/dates; the backend enforces cach_xac_dinh.
            // Percentages and parent status are calculated, never stored in extra columns.

            $table->id();
            $table->unsignedBigInteger('ho_so_du_hoc_id');
            $table->unsignedBigInteger('giai_doan_ho_so_id');
            $table->enum('trang_thai', ['NOT_STARTED', 'PROCESSING', 'COMPLETED', 'NEEDS_SUPPLEMENT', 'NOT_APPLICABLE'])->nullable();
            $table->dateTime('ngay_bat_dau')->nullable();
            $table->dateTime('ngay_hoan_thanh')->nullable();
            $table->text('ghi_chu')->nullable();
            $table->text('ly_do_khong_ap_dung')->nullable();
            $table->unsignedBigInteger('nguoi_cap_nhat_id')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();

            $table->unique(['ho_so_du_hoc_id', 'giai_doan_ho_so_id'], 'tien_do_ho_so_u1_unique');

            $table->index(['ho_so_du_hoc_id', 'trang_thai'], 'tien_do_ho_so_idx_1');
            $table->index(['giai_doan_ho_so_id'], 'tien_do_ho_so_idx_2');
            $table->index(['nguoi_cap_nhat_id'], 'tien_do_ho_so_idx_3');

            $table->foreign('ho_so_du_hoc_id', 'tien_do_ho_so_ho_so_du_hoc_id_foreign')
                ->references('id')->on('ho_so_du_hoc')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('giai_doan_ho_so_id', 'tien_do_ho_so_giai_doan_ho_so_id_foreign')
                ->references('id')->on('giai_doan_ho_so')
                ->onDelete('restrict')->onUpdate('restrict');
            $table->foreign('nguoi_cap_nhat_id', 'tien_do_ho_so_nguoi_cap_nhat_id_foreign')
                ->references('id')->on('nguoi_dung')
                ->onDelete('restrict')->onUpdate('restrict');
        });

        // Laravel 12 Blueprint has no native CHECK builder; only these constraints use SQL.
        DB::statement(<<<'SQL'
            ALTER TABLE tien_do_ho_so
                ADD CONSTRAINT chk_tien_do_ho_so_ngay_hoan_thanh CHECK ((trang_thai IS NOT NULL AND trang_thai = 'COMPLETED' AND ngay_bat_dau IS NOT NULL AND ngay_hoan_thanh IS NOT NULL AND ngay_bat_dau <= ngay_hoan_thanh) OR ((trang_thai IS NULL OR trang_thai <> 'COMPLETED') AND ngay_hoan_thanh IS NULL)),
                ADD CONSTRAINT chk_tien_do_ho_so_khong_ap_dung CHECK (trang_thai IS NULL OR trang_thai <> 'NOT_APPLICABLE' OR (ly_do_khong_ap_dung IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_khong_ap_dung)) > 0))
            SQL);
    }

    public function down(): void
    {
        // Roll back in reverse migration order; keep FK checks enabled.
        Schema::dropIfExists('tien_do_ho_so');
    }
};
