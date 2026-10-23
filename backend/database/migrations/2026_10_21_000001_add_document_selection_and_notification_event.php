<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Pending explicit deployment approval. No backfill or business-data update.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('giay_to_ho_so', function (Blueprint $table) {
            $table->boolean('yeu_cau_nop')->nullable();
        });
        Schema::table('thong_bao', function (Blueprint $table) {
            $table->unsignedBigInteger('lich_su_giay_to_id')->nullable();
            $table->foreign('lich_su_giay_to_id', 'thong_bao_su_kien_fk')->references('id')->on('lich_su_giay_to')->restrictOnDelete()->restrictOnUpdate();
            $table->unique(['nguoi_nhan_id', 'lich_su_giay_to_id'], 'thong_bao_nguoi_su_kien_unique');
        });
    }

    public function down(): void
    {
        if (DB::table('giay_to_ho_so')->whereNotNull('yeu_cau_nop')->exists()
            || DB::table('thong_bao')->whereNotNull('lich_su_giay_to_id')->exists()) {
            throw new RuntimeException('Cannot remove document selections or notification history.');
        }
        Schema::table('thong_bao', function (Blueprint $table) {
            $table->dropForeign('thong_bao_su_kien_fk');
            $table->dropUnique('thong_bao_nguoi_su_kien_unique');
            $table->dropColumn('lich_su_giay_to_id');
        });
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => $table->dropColumn('yeu_cau_nop'));
    }
};
