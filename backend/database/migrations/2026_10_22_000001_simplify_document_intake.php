<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Additive only. Deployment requires separate approval; no backfill or catalog changes.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('giay_to_ho_so', function (Blueprint $table) {
            $table->unsignedSmallInteger('so_ban_can_nop')->nullable();
            $table->unsignedSmallInteger('so_ban_da_nhan')->nullable();
            $table->text('huong_dan_nop')->nullable();
            $table->boolean('ban_giay_hop_le')->nullable();
            $table->timestamp('yeu_cau_nop_luc')->nullable();
            $table->string('yeu_cau_nop_nguon', 64)->nullable();
        });
    }

    public function down(): void
    {
        $columns = ['so_ban_can_nop', 'so_ban_da_nhan', 'huong_dan_nop', 'ban_giay_hop_le', 'yeu_cau_nop_luc', 'yeu_cau_nop_nguon'];
        foreach ($columns as $column) {
            if (DB::table('giay_to_ho_so')->whereNotNull($column)->exists()) {
                throw new RuntimeException('Cannot remove saved intake requirements, receipts or submission requests.');
            }
        }
        Schema::table('giay_to_ho_so', fn (Blueprint $table) => $table->dropColumn($columns));
    }
};
