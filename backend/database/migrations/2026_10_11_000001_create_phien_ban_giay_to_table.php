<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('phien_ban_giay_to', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('giay_to_ho_so_id');
            $table->unsignedInteger('so_phien_ban');
            $table->string('disk', 50);
            $table->string('duong_dan_file', 500);
            $table->string('ten_file_goc', 255);
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('kich_thuoc');
            $table->char('sha256', 64);
            $table->unsignedBigInteger('nguoi_tai_len_id');
            $table->dateTime('created_at')->useCurrent();
            $table->enum('trang_thai_duyet', ['CHO_DUYET', 'CHAP_NHAN', 'TU_CHOI'])->default('CHO_DUYET');
            $table->unsignedBigInteger('nguoi_duyet_id')->nullable();
            $table->dateTime('duyet_luc')->nullable();
            $table->text('ly_do_tu_choi')->nullable();
            $table->unique(['giay_to_ho_so_id', 'so_phien_ban'], 'phien_ban_giay_to_so_unique');
            $table->unique(['id', 'giay_to_ho_so_id'], 'phien_ban_giay_to_owner_unique');
            $table->unique(['disk', 'duong_dan_file'], 'phien_ban_giay_to_path_unique');
            $table->foreign('giay_to_ho_so_id')->references('id')->on('giay_to_ho_so')->restrictOnDelete()->restrictOnUpdate();
            foreach (['nguoi_tai_len_id', 'nguoi_duyet_id'] as $column) {
                $table->index($column);
                $table->foreign($column)->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
            }
        });
        DB::statement(<<<'SQL'
            ALTER TABLE phien_ban_giay_to
                ADD CONSTRAINT chk_phien_ban_giay_to_size CHECK (so_phien_ban > 0 AND kich_thuoc > 0 AND kich_thuoc <= 10485760),
                ADD CONSTRAINT chk_phien_ban_giay_to_duyet CHECK ((trang_thai_duyet = 'CHO_DUYET' AND nguoi_duyet_id IS NULL AND duyet_luc IS NULL AND ly_do_tu_choi IS NULL) OR (trang_thai_duyet = 'CHAP_NHAN' AND nguoi_duyet_id IS NOT NULL AND duyet_luc IS NOT NULL AND ly_do_tu_choi IS NULL) OR (trang_thai_duyet = 'TU_CHOI' AND nguoi_duyet_id IS NOT NULL AND duyet_luc IS NOT NULL AND ly_do_tu_choi IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do_tu_choi)) > 0))
            SQL);
    }

    public function down(): void
    {
        if (DB::table('phien_ban_giay_to')->exists()) {
            throw new RuntimeException('Không rollback khi còn phiên bản giấy tờ cần giữ.');
        }
        Schema::dropIfExists('phien_ban_giay_to');
    }
};
