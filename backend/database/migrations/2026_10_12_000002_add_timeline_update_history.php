<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const STATES = ['NOT_STARTED', 'PROCESSING', 'COMPLETED', 'NEEDS_SUPPLEMENT', 'NOT_APPLICABLE'];

    public const HISTORY_CHECK = "phien_ban > 0
        AND ((trang_thai_sau = 'COMPLETED' AND ngay_bat_dau_sau IS NOT NULL AND ngay_hoan_thanh_sau IS NOT NULL AND ngay_bat_dau_sau <= ngay_hoan_thanh_sau)
            OR (trang_thai_sau <> 'COMPLETED' AND ngay_hoan_thanh_sau IS NULL))
        AND (trang_thai_sau <> 'PROCESSING' OR ngay_bat_dau_sau IS NOT NULL)
        AND (trang_thai_sau <> 'NEEDS_SUPPLEMENT' OR (noi_dung_cong_khai_sau IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_cong_khai_sau)) > 0))
        AND (trang_thai_sau <> 'NOT_APPLICABLE' OR (ly_do_khong_ap_dung_sau IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_khong_ap_dung_sau)) > 0))
        AND (trang_thai_truoc IS NULL OR trang_thai_truoc <> 'COMPLETED' OR trang_thai_sau = 'COMPLETED' OR (ly_do_thay_doi IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_thay_doi)) > 0))";

    public function up(): void
    {
        Schema::table('tien_do_ho_so', function (Blueprint $table) {
            $table->text('noi_dung_cong_khai')->nullable();
            $table->unsignedBigInteger('phien_ban')->default(0);
            $table->unique(['id', 'ho_so_du_hoc_id'], 'tien_do_owner_t2_unique');
        });
        Schema::create('lich_su_tien_do_ho_so', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('tien_do_ho_so_id');
            $table->unsignedBigInteger('ho_so_du_hoc_id');
            $table->unsignedBigInteger('phien_ban');
            $table->unsignedBigInteger('nguoi_cap_nhat_id');
            $table->enum('trang_thai_truoc', self::STATES)->nullable();
            $table->enum('trang_thai_sau', self::STATES);
            foreach (['truoc', 'sau'] as $side) {
                $table->dateTime('ngay_bat_dau_'.$side)->nullable();
                $table->dateTime('ngay_hoan_thanh_'.$side)->nullable();
                $table->text('ghi_chu_'.$side)->nullable();
                $table->text('noi_dung_cong_khai_'.$side)->nullable();
                $table->text('ly_do_khong_ap_dung_'.$side)->nullable();
            }
            $table->text('ly_do_thay_doi')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->unique(['tien_do_ho_so_id', 'phien_ban'], 'ls_tien_do_version_unique');
            $table->index(['tien_do_ho_so_id', 'id'], 'ls_tien_do_owner_idx');
            $table->index(['tien_do_ho_so_id', 'ho_so_du_hoc_id'], 'ls_tien_do_file_idx');
            $table->index('nguoi_cap_nhat_id', 'ls_tien_do_actor_idx');
            $table->foreign(['tien_do_ho_so_id', 'ho_so_du_hoc_id'], 'ls_tien_do_owner_fk')
                ->references(['id', 'ho_so_du_hoc_id'])->on('tien_do_ho_so')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('nguoi_cap_nhat_id', 'ls_tien_do_actor_fk')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement('ALTER TABLE lich_su_tien_do_ho_so ADD CONSTRAINT chk_ls_tien_do_t2 CHECK ('.self::HISTORY_CHECK.')');
    }

    public function down(): void
    {
        if (DB::table('lich_su_tien_do_ho_so')->exists()
            || DB::table('tien_do_ho_so')->where('phien_ban', '>', 0)->orWhereNotNull('noi_dung_cong_khai')->exists()) {
            throw new RuntimeException('Không rollback T2 khi đã có lịch sử hoặc nội dung tiến độ mới cần giữ.');
        }
        Schema::dropIfExists('lich_su_tien_do_ho_so');
        Schema::table('tien_do_ho_so', function (Blueprint $table) {
            $table->dropUnique('tien_do_owner_t2_unique');
            $table->dropColumn(['noi_dung_cong_khai', 'phien_ban']);
        });
    }
};
