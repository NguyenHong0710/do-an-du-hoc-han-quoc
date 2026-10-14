<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lich_su_chon_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('ho_so_du_hoc_id');
            $table->unsignedBigInteger('dang_ky_truong_id')->nullable();
            $table->unsignedBigInteger('chuong_trinh_truoc_id')->nullable();
            $table->unsignedBigInteger('chuong_trinh_sau_id')->nullable();
            $table->enum('su_kien', ['CHON', 'DOI', 'BO']);
            $table->unsignedBigInteger('nguoi_thuc_hien_id');
            $table->text('ly_do')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->index(['ho_so_du_hoc_id', 'id'], 'lich_su_chon_truong_ho_so_id_idx');
            $table->foreign('ho_so_du_hoc_id')->references('id')->on('ho_so_du_hoc')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('dang_ky_truong_id')->references('id')->on('dang_ky_truong')->restrictOnDelete()->restrictOnUpdate();
            foreach (['chuong_trinh_truoc_id', 'chuong_trinh_sau_id'] as $column) {
                $table->index($column);
                $table->foreign($column)->references('id')->on('chuong_trinh_truong')->restrictOnDelete()->restrictOnUpdate();
            }
            $table->index('dang_ky_truong_id');
            $table->index('nguoi_thuc_hien_id');
            $table->foreign('nguoi_thuc_hien_id')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement(<<<'SQL'
            ALTER TABLE lich_su_chon_truong
                ADD CONSTRAINT chk_lich_su_chon_truong CHECK ((su_kien = 'CHON' AND dang_ky_truong_id IS NOT NULL AND chuong_trinh_sau_id IS NOT NULL) OR (su_kien = 'DOI' AND dang_ky_truong_id IS NOT NULL AND chuong_trinh_truoc_id IS NOT NULL AND chuong_trinh_sau_id IS NOT NULL AND chuong_trinh_truoc_id <> chuong_trinh_sau_id AND ly_do IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do)) > 0) OR (su_kien = 'BO' AND dang_ky_truong_id IS NULL AND chuong_trinh_truoc_id IS NOT NULL AND chuong_trinh_sau_id IS NULL AND ly_do IS NOT NULL AND CHAR_LENGTH(TRIM(ly_do)) > 0))
            SQL);
    }

    public function down(): void
    {
        if (DB::table('lich_su_chon_truong')->exists()) {
            throw new RuntimeException('Không rollback: đã có lịch sử chọn trường cần giữ.');
        }
        Schema::dropIfExists('lich_su_chon_truong');
    }
};
