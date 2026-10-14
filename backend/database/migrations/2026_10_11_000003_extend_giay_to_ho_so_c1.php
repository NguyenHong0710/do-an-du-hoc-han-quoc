<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public const PAPER_CHECK = "(trang_thai_ban_giay = 'DA_NHAN' AND ngay_nhan_ban_giay IS NOT NULL AND nguoi_nhan_ban_giay_id IS NOT NULL) OR (trang_thai_ban_giay IN ('CHUA_XAC_NHAN','CHUA_NHAN') AND ngay_nhan_ban_giay IS NULL AND nguoi_nhan_ban_giay_id IS NULL)";

    public static function columns(Blueprint $table): void
    {
        $table->unsignedBigInteger('phien_ban_hien_tai_id')->nullable();
        $table->enum('trang_thai_ban_giay', ['CHUA_XAC_NHAN', 'CHUA_NHAN', 'DA_NHAN'])->default('CHUA_XAC_NHAN');
        $table->dateTime('ngay_nhan_ban_giay')->nullable();
        $table->unsignedBigInteger('nguoi_nhan_ban_giay_id')->nullable();
        $table->index(['phien_ban_hien_tai_id', 'id'], 'giay_to_current_version_idx');
        $table->index('nguoi_nhan_ban_giay_id', 'giay_to_paper_receiver_idx');
        $table->foreign(['phien_ban_hien_tai_id', 'id'], 'giay_to_current_version_fk')
            ->references(['id', 'giay_to_ho_so_id'])->on('phien_ban_giay_to')->restrictOnDelete()->restrictOnUpdate();
        $table->foreign('nguoi_nhan_ban_giay_id', 'giay_to_paper_receiver_fk')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
    }

    public function up(): void
    {
        // Legacy paths cannot be silently promoted into verified private versions.
        if (DB::table('giay_to_ho_so')->whereNotNull('duong_dan_file')->exists()) {
            throw new RuntimeException('Có đường dẫn file cũ: cần rà soát và lập phương án chuyển trước khi chạy C1.');
        }
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => self::columns($table));
        DB::statement('ALTER TABLE giay_to_ho_so ADD CONSTRAINT chk_giay_to_ban_giay CHECK ('.self::PAPER_CHECK.')');
    }

    public function down(): void
    {
        if (DB::table('phien_ban_giay_to')->exists() || DB::table('lich_su_giay_to')->exists()
            || DB::table('giay_to_ho_so')->whereNotNull('phien_ban_hien_tai_id')->orWhere('trang_thai_ban_giay', '<>', 'CHUA_XAC_NHAN')
                ->orWhereNotNull('ngay_nhan_ban_giay')->orWhereNotNull('nguoi_nhan_ban_giay_id')->exists()) {
            throw new RuntimeException('Không rollback C1: đã có dữ liệu giấy tờ hoặc bản giấy cần giữ.');
        }
        DB::statement('ALTER TABLE giay_to_ho_so DROP CONSTRAINT chk_giay_to_ban_giay');
        Schema::table('giay_to_ho_so', function (Blueprint $table) {
            $table->dropForeign('giay_to_current_version_fk');
            $table->dropForeign('giay_to_paper_receiver_fk');
            $table->dropIndex('giay_to_current_version_idx');
            $table->dropIndex('giay_to_paper_receiver_idx');
            $table->dropColumn(['phien_ban_hien_tai_id', 'trang_thai_ban_giay', 'ngay_nhan_ban_giay', 'nguoi_nhan_ban_giay_id']);
        });
    }
};
