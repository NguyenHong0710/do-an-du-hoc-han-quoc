<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hop_dong', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ho_so_du_hoc_id')->constrained('ho_so_du_hoc')->restrictOnDelete();
            $t->unsignedInteger('luot_ky');
            $t->string('so_hop_dong', 100);
            $t->decimal('tong_usd', 15, 2);
            $t->enum('trang_thai', ['NHAP', 'CHO_HOC_VIEN', 'CHO_KIEM_TRA', 'CAN_NOP_LAI', 'CHO_HP_KY', 'CHO_ADMIN', 'HOAN_TAT']);
            $t->unsignedInteger('phien_ban')->default(0);
            $t->foreignId('nguoi_tao_id')->constrained('nguoi_dung')->restrictOnDelete();
            $t->foreignId('nguoi_xac_nhan_id')->nullable()->constrained('nguoi_dung')->restrictOnDelete();
            $t->dateTime('hoan_tat_luc')->nullable();
            $t->timestamps();
            $t->unique(['ho_so_du_hoc_id', 'luot_ky']);
        });
        Schema::create('tep_hop_dong', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hop_dong_id')->constrained('hop_dong')->restrictOnDelete();
            $t->enum('loai', ['HP_GUI', 'HOC_VIEN_KY', 'HAI_BEN_KY']);
            $t->unsignedInteger('phien_ban');
            $t->json('files');
            $t->foreignId('nguoi_tai_len_id')->constrained('nguoi_dung')->restrictOnDelete();
            $t->dateTime('created_at');
            $t->unique(['hop_dong_id', 'loai', 'phien_ban']);
        });
        Schema::create('lich_su_hop_dong', function (Blueprint $t) {
            $t->id();
            $t->foreignId('hop_dong_id')->constrained('hop_dong')->restrictOnDelete();
            $t->foreignId('nguoi_thuc_hien_id')->constrained('nguoi_dung')->restrictOnDelete();
            $t->string('su_kien', 60);
            $t->text('noi_dung');
            $t->json('truoc')->nullable();
            $t->json('sau');
            $t->dateTime('created_at');
            $t->index(['hop_dong_id', 'id']);
        });
        Schema::table('thong_bao', function (Blueprint $t) {
            $t->foreignId('lich_su_hop_dong_id')->nullable()->constrained('lich_su_hop_dong')->restrictOnDelete();
            $t->unique(['nguoi_nhan_id', 'lich_su_hop_dong_id'], 'uq_thong_bao_hop_dong');
        });
    }

    public function down(): void
    {
        // Preserve signed files and history: rollback is allowed only before use.
        if (DB::table('hop_dong')->exists()) {
            throw new RuntimeException('Không rollback khi đã có hợp đồng. Cần phương án bảo toàn dữ liệu.');
        }
        Schema::table('thong_bao', function (Blueprint $t) {
            $t->dropForeign(['lich_su_hop_dong_id']);
            $t->dropUnique('uq_thong_bao_hop_dong');
            $t->dropColumn('lich_su_hop_dong_id');
        });
        Schema::dropIfExists('lich_su_hop_dong');
        Schema::dropIfExists('tep_hop_dong');
        Schema::dropIfExists('hop_dong');
    }
};
