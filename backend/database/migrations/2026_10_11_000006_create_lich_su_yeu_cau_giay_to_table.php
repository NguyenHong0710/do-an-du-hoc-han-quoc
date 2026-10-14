<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lich_su_yeu_cau_giay_to', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('yeu_cau_giay_to_truong_id');
            $table->enum('su_kien', ['TAO', 'SUA', 'CHON_PHIEN_BAN', 'TAI_LEN', 'XU_LY', 'DUYET', 'TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN', 'BAN_GIAY']);
            $table->json('truoc')->nullable();
            $table->json('sau');
            $table->unsignedBigInteger('phien_ban_truoc_id')->nullable();
            $table->unsignedBigInteger('phien_ban_sau_id')->nullable();
            $table->text('noi_dung_cong_khai')->nullable();
            $table->text('ghi_chu_noi_bo')->nullable();
            $table->text('ghi_chu_noi_bo_truoc')->nullable();
            $table->text('ghi_chu_noi_bo_sau')->nullable();
            $table->unsignedBigInteger('nguoi_thuc_hien_id');
            $table->dateTime('created_at')->useCurrent();
            $table->index(['yeu_cau_giay_to_truong_id', 'id'], 'ls_yct_owner_idx');
            foreach (['yeu_cau_giay_to_truong_id' => 'yeu_cau_giay_to_truong', 'phien_ban_truoc_id' => 'phien_ban_giay_to',
                'phien_ban_sau_id' => 'phien_ban_giay_to', 'nguoi_thuc_hien_id' => 'nguoi_dung'] as $column => $target) {
                $table->foreign($column, 'ls_yct_'.$column.'_fk')->references('id')->on($target)->restrictOnDelete()->restrictOnUpdate();
            }
        });
        DB::statement(<<<'SQL'
            ALTER TABLE lich_su_yeu_cau_giay_to ADD CONSTRAINT chk_ls_yct_reason CHECK (su_kien NOT IN ('TU_CHOI','YEU_CAU_BO_SUNG','MIEN','BO_MIEN') OR (noi_dung_cong_khai IS NOT NULL AND CHAR_LENGTH(TRIM(noi_dung_cong_khai)) > 0))
            SQL);
    }

    public function down(): void
    {
        if (DB::table('lich_su_yeu_cau_giay_to')->exists()) {
            throw new RuntimeException('Không rollback khi có lịch sử checklist cần giữ.');
        }
        Schema::dropIfExists('lich_su_yeu_cau_giay_to');
    }
};
