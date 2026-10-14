<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lich_su_giay_to', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('giay_to_ho_so_id');
            $table->unsignedBigInteger('phien_ban_giay_to_id')->nullable();
            $table->enum('su_kien', ['TAI_LEN', 'XU_LY', 'DUYET', 'TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN', 'BAN_GIAY']);
            $states = ['NOT_SUBMITTED', 'SUBMITTED', 'NEEDS_SUPPLEMENT', 'PROCESSING', 'COMPLETED', 'NOT_REQUIRED'];
            $table->enum('trang_thai_truoc', $states);
            $table->enum('trang_thai_sau', $states);
            $table->text('noi_dung_cong_khai')->nullable();
            $table->text('ghi_chu_noi_bo')->nullable();
            $table->enum('ban_giay_truoc', ['CHUA_XAC_NHAN', 'CHUA_NHAN', 'DA_NHAN']);
            $table->enum('ban_giay_sau', ['CHUA_XAC_NHAN', 'CHUA_NHAN', 'DA_NHAN']);
            $table->dateTime('ngay_nhan_truoc')->nullable();
            $table->dateTime('ngay_nhan_sau')->nullable();
            $table->unsignedBigInteger('nguoi_thuc_hien_id');
            $table->dateTime('created_at')->useCurrent();
            $table->index(['giay_to_ho_so_id', 'id'], 'lich_su_giay_to_owner_idx');
            $table->index('nguoi_thuc_hien_id');
            $table->index(['phien_ban_giay_to_id', 'giay_to_ho_so_id'], 'lich_su_giay_to_version_idx');
            $table->foreign('giay_to_ho_so_id')->references('id')->on('giay_to_ho_so')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('nguoi_thuc_hien_id')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['phien_ban_giay_to_id', 'giay_to_ho_so_id'], 'lich_su_giay_to_version_fk')
                ->references(['id', 'giay_to_ho_so_id'])->on('phien_ban_giay_to')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE lich_su_giay_to
                ADD CONSTRAINT chk_lich_su_giay_to_reason CHECK (su_kien NOT IN ('TU_CHOI','YEU_CAU_BO_SUNG','MIEN','BO_MIEN') OR (noi_dung_cong_khai IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_cong_khai)) > 0)),
                ADD CONSTRAINT chk_lich_su_giay_to_version CHECK (su_kien NOT IN ('TAI_LEN','XU_LY','DUYET','TU_CHOI') OR phien_ban_giay_to_id IS NOT NULL)
            SQL);
    }

    public function down(): void
    {
        if (DB::table('lich_su_giay_to')->exists()) {
            throw new RuntimeException('Không rollback khi còn lịch sử giấy tờ cần giữ.');
        }
        Schema::dropIfExists('lich_su_giay_to');
    }
};
