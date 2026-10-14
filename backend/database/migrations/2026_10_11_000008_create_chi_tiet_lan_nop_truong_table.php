<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('yeu_cau_giay_to_truong', fn (Blueprint $table) => $table->unique(['id', 'dang_ky_truong_id'], 'yct_owner_c3_unique'));
        Schema::create('chi_tiet_lan_nop_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('lan_nop_id');
            $table->unsignedBigInteger('dang_ky_truong_id');
            $table->unsignedBigInteger('yeu_cau_giay_to_truong_id');
            $table->unsignedBigInteger('phien_ban_giay_to_id')->nullable();
            $table->enum('trang_thai', ['COMPLETED', 'NOT_REQUIRED']);
            $table->json('snapshot');
            $table->unique(['lan_nop_id', 'yeu_cau_giay_to_truong_id'], 'chi_tiet_lan_nop_unique');
            $table->foreign(['lan_nop_id', 'dang_ky_truong_id'], 'ct_nop_lan_owner_fk')->references(['id', 'dang_ky_truong_id'])->on('lan_nop_ho_so_truong')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign(['yeu_cau_giay_to_truong_id', 'dang_ky_truong_id'], 'ct_nop_yct_owner_fk')->references(['id', 'dang_ky_truong_id'])->on('yeu_cau_giay_to_truong')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('phien_ban_giay_to_id', 'ct_nop_version_fk')->references('id')->on('phien_ban_giay_to')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE chi_tiet_lan_nop_truong ADD CONSTRAINT chk_ct_nop_file CHECK ((trang_thai = 'COMPLETED' AND phien_ban_giay_to_id IS NOT NULL) OR (trang_thai = 'NOT_REQUIRED' AND phien_ban_giay_to_id IS NULL))");
    }

    public function down(): void
    {
        if (DB::table('chi_tiet_lan_nop_truong')->exists()) {
            throw new RuntimeException('Không rollback snapshot lần nộp đã xác nhận.');
        }
        Schema::dropIfExists('chi_tiet_lan_nop_truong');
        Schema::table('yeu_cau_giay_to_truong', fn (Blueprint $table) => $table->dropUnique('yct_owner_c3_unique'));
    }
};
