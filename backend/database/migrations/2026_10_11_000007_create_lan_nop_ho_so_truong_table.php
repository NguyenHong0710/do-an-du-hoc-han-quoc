<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lan_nop_ho_so_truong', function (Blueprint $table) {
            $table->engine('InnoDB');
            $table->charset('utf8mb4');
            $table->collation('utf8mb4_unicode_ci');
            $table->id();
            $table->unsignedBigInteger('dang_ky_truong_id');
            $table->unsignedInteger('so_lan_nop');
            $table->enum('loai', ['LAN_DAU', 'BO_SUNG']);
            $table->unsignedBigInteger('nguoi_xac_nhan_id');
            $table->dateTime('nop_luc');
            $table->uuid('ma_chong_trung');
            $table->char('hash_request', 64);
            $table->char('hash_noi_dung', 64);
            $table->text('ghi_chu_noi_bo')->nullable();
            $table->dateTime('created_at')->useCurrent();
            $table->unique(['dang_ky_truong_id', 'so_lan_nop'], 'lan_nop_so_unique');
            $table->unique(['dang_ky_truong_id', 'ma_chong_trung'], 'lan_nop_request_unique');
            $table->unique(['id', 'dang_ky_truong_id'], 'lan_nop_owner_unique');
            $table->foreign('dang_ky_truong_id')->references('id')->on('dang_ky_truong')->restrictOnDelete()->restrictOnUpdate();
            $table->foreign('nguoi_xac_nhan_id')->references('id')->on('nguoi_dung')->restrictOnDelete()->restrictOnUpdate();
        });
        DB::statement("ALTER TABLE lan_nop_ho_so_truong ADD CONSTRAINT chk_lan_nop_loai CHECK ((so_lan_nop = 1 AND loai = 'LAN_DAU') OR (so_lan_nop > 1 AND loai = 'BO_SUNG'))");
    }

    public function down(): void
    {
        if (DB::table('lan_nop_ho_so_truong')->exists()) {
            throw new RuntimeException('Không rollback khi có bằng chứng lần nộp.');
        }
        Schema::dropIfExists('lan_nop_ho_so_truong');
    }
};
