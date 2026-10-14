<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lich_su_dang_ky_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('dang_ky_truong_id');
            $table->enum('su_kien', ['TAO', 'RUT']);
            $states = ['CHUAN_BI', 'DA_NOP', 'CHO_PHONG_VAN', 'DAU', 'TRUOT', 'RUT'];
            $table->enum('trang_thai_truoc', $states)->nullable();
            $table->enum('trang_thai_sau', $states);
            $table->unsignedBigInteger('nguoi_thuc_hien_id');
            $table->text('ly_do')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->index(['dang_ky_truong_id', 'id'], 'lich_su_dang_ky_truong_dang_ky_id_idx');
            $table->index('nguoi_thuc_hien_id');
            $table->foreign('dang_ky_truong_id')->references('id')->on('dang_ky_truong')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('nguoi_thuc_hien_id')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE lich_su_dang_ky_truong
                ADD CONSTRAINT chk_lich_su_dang_ky_truong_b1 CHECK ((su_kien = 'TAO' AND trang_thai_truoc IS NULL AND trang_thai_sau = 'CHUAN_BI') OR (su_kien = 'RUT' AND trang_thai_truoc IS NOT NULL AND trang_thai_truoc = 'CHUAN_BI' AND trang_thai_sau = 'RUT' AND ly_do IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do)) > 0))
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('lich_su_dang_ky_truong');
    }
};
