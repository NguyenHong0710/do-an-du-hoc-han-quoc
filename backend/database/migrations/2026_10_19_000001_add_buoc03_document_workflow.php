<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Additive only: no inferred quantities, catalog rewrites or legacy status updates.
        Schema::table('giay_to_ho_so', function (Blueprint $table) {
            $table->dateTime('cau_hinh_ban_giay_luc')->nullable();
            $table->boolean('can_dich_thuat')->nullable();
            $table->boolean('can_cong_chung')->nullable();
            $table->boolean('thuoc_bo_tem')->nullable();
            $table->string('dich_thuat', 24)->nullable();
            $table->string('cong_chung', 24)->nullable();
            $table->string('dich_thuat_nguon', 64)->nullable();
            $table->string('cong_chung_nguon', 64)->nullable();
        });
        Schema::create('ban_giay_ho_so', function (Blueprint $table) {
            $table->id();
            $table->foreignId('giay_to_ho_so_id')->constrained('giay_to_ho_so')->restrictOnDelete();
            $table->string('loai_ban', 100);
            $table->unsignedInteger('so_can_nop')->nullable();
            $table->unsignedInteger('so_da_nhan')->nullable();
            $table->boolean('ap_dung')->default(true);
            $table->timestamps();
            $table->unique(['giay_to_ho_so_id', 'loai_ban']);
        });
        Schema::table('lich_su_giay_to', function (Blueprint $table) {
            $table->string('su_kien', 40)->change();
            $table->json('chi_tiet_truoc')->nullable();
            $table->json('chi_tiet_sau')->nullable();
        });
        Schema::table('tien_do_ho_so', fn (Blueprint $table) => $table->string('bang_chung_buoc03', 64)->nullable());
        Schema::table('lich_su_tien_do_ho_so', function (Blueprint $table) {
            $table->string('bang_chung_buoc03_truoc', 64)->nullable();
            $table->string('bang_chung_buoc03_sau', 64)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('ban_giay_ho_so')->exists()
            || DB::table('giay_to_ho_so')->where(function ($query) {
                foreach (['cau_hinh_ban_giay_luc', 'can_dich_thuat', 'can_cong_chung', 'thuoc_bo_tem',
                    'dich_thuat', 'cong_chung', 'dich_thuat_nguon', 'cong_chung_nguon'] as $column) {
                    $query->orWhereNotNull($column);
                }
            })->exists()
            || DB::table('lich_su_giay_to')->whereNotNull('chi_tiet_truoc')->orWhereNotNull('chi_tiet_sau')
                ->orWhereNotIn('su_kien', ['TAI_LEN', 'XU_LY', 'DUYET', 'TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN', 'BAN_GIAY'])->exists()
            || DB::table('tien_do_ho_so')->whereNotNull('bang_chung_buoc03')->exists()
            || DB::table('lich_su_tien_do_ho_so')->whereNotNull('bang_chung_buoc03_truoc')->orWhereNotNull('bang_chung_buoc03_sau')->exists()) {
            throw new RuntimeException('Không rollback Bước 03 khi đã có cấu hình, số bản hoặc bằng chứng/lịch sử cần giữ.');
        }
        Schema::table('lich_su_tien_do_ho_so', fn (Blueprint $table) => $table->dropColumn(['bang_chung_buoc03_truoc', 'bang_chung_buoc03_sau']));
        Schema::table('tien_do_ho_so', fn (Blueprint $table) => $table->dropColumn('bang_chung_buoc03'));
        Schema::table('lich_su_giay_to', function (Blueprint $table) {
            $table->dropColumn(['chi_tiet_truoc', 'chi_tiet_sau']);
            $table->enum('su_kien', ['TAI_LEN', 'XU_LY', 'DUYET', 'TU_CHOI', 'YEU_CAU_BO_SUNG', 'MIEN', 'BO_MIEN', 'BAN_GIAY'])->change();
        });
        Schema::dropIfExists('ban_giay_ho_so');
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => $table->dropColumn(['cau_hinh_ban_giay_luc', 'can_dich_thuat', 'can_cong_chung', 'thuoc_bo_tem', 'dich_thuat', 'cong_chung', 'dich_thuat_nguon', 'cong_chung_nguon']));
    }
};
