<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('yeu_cau_giay_to_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('dang_ky_truong_id');
            $table->string('ma_yeu_cau', 50);
            $table->string('ten_yeu_cau', 255);
            $table->text('mo_ta')->nullable();
            $table->unsignedBigInteger('loai_giay_to_id')->nullable();
            $table->enum('nguon_tai_lieu', ['CHUNG', 'RIENG']);
            $table->unsignedBigInteger('phien_ban_duoc_chon_id')->nullable();
            $table->enum('trang_thai', ['NOT_SUBMITTED', 'SUBMITTED', 'PROCESSING', 'NEEDS_SUPPLEMENT', 'COMPLETED', 'NOT_REQUIRED'])->default('NOT_SUBMITTED');
            $table->text('noi_dung_yeu_cau_bo_sung')->nullable();
            $table->text('ly_do_khong_yeu_cau')->nullable();
            $table->boolean('yeu_cau_ban_giay')->default(false);
            $table->enum('trang_thai_ban_giay', ['CHUA_XAC_NHAN', 'CHUA_NHAN', 'DA_NHAN'])->default('CHUA_XAC_NHAN');
            $table->dateTime('ngay_nhan_ban_giay')->nullable();
            $table->unsignedBigInteger('nguoi_nhan_ban_giay_id')->nullable();
            $table->text('ghi_chu_noi_bo')->nullable();
            $table->unsignedBigInteger('nguoi_tao_id');
            $table->unsignedBigInteger('nguoi_cap_nhat_id');
            $table->dateTime('created_at')->useCurrent();
            $table->dateTime('updated_at')->useCurrent();
            $table->unique(['dang_ky_truong_id', 'ma_yeu_cau'], 'yeu_cau_truong_ma_unique');
            $table->index(['dang_ky_truong_id', 'trang_thai'], 'yeu_cau_truong_state_idx');
            foreach (['dang_ky_truong_id' => 'dang_ky_truong', 'loai_giay_to_id' => 'loai_giay_to',
                'phien_ban_duoc_chon_id' => 'phien_ban_giay_to', 'nguoi_nhan_ban_giay_id' => 'nguoi_dung',
                'nguoi_tao_id' => 'nguoi_dung', 'nguoi_cap_nhat_id' => 'nguoi_dung'] as $column => $target) {
                $table->foreign($column, 'yct_'.$column.'_fk')->references('id')->on($target)->restrictOnDelete()->restrictOnUpdate();
            }
        });
        DB::statement(<<<'SQL'
            ALTER TABLE yeu_cau_giay_to_truong
                ADD CONSTRAINT chk_yct_source CHECK ((nguon_tai_lieu = 'CHUNG' AND loai_giay_to_id IS NOT NULL) OR (nguon_tai_lieu = 'RIENG' AND loai_giay_to_id IS NULL)),
                ADD CONSTRAINT chk_yct_reason CHECK ((trang_thai <> 'NEEDS_SUPPLEMENT' OR (noi_dung_yeu_cau_bo_sung IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_yeu_cau_bo_sung)) > 0)) AND (trang_thai <> 'NOT_REQUIRED' OR (ly_do_khong_yeu_cau IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_khong_yeu_cau)) > 0))),
                ADD CONSTRAINT chk_yct_file CHECK (trang_thai NOT IN ('SUBMITTED','PROCESSING','COMPLETED') OR phien_ban_duoc_chon_id IS NOT NULL),
                ADD CONSTRAINT chk_yct_paper CHECK (yeu_cau_ban_giay IN (0,1) AND (yeu_cau_ban_giay = 1 OR trang_thai_ban_giay = 'CHUA_XAC_NHAN') AND ((trang_thai_ban_giay = 'DA_NHAN' AND ngay_nhan_ban_giay IS NOT NULL AND nguoi_nhan_ban_giay_id IS NOT NULL) OR (trang_thai_ban_giay <> 'DA_NHAN' AND ngay_nhan_ban_giay IS NULL AND nguoi_nhan_ban_giay_id IS NULL)))
            SQL);
    }

    public function down(): void
    {
        if (DB::table('yeu_cau_giay_to_truong')->exists()) {
            throw new RuntimeException('Không rollback khi có checklist cần giữ.');
        }
        Schema::dropIfExists('yeu_cau_giay_to_truong');
    }
};
