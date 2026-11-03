<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('sepay_nghiem_thu',function(Blueprint $t){
            $t->id(); $t->string('ma',20)->unique(); $t->string('moi_truong',16);
            $t->string('tai_khoan',50); $t->string('gateway',50); $t->unsignedInteger('vnd')->default(5000);
            $t->unsignedBigInteger('nguoi_tao_id'); $t->dateTime('tao_luc'); $t->dateTime('het_han_luc');
            $t->unsignedBigInteger('giao_dich_xac_minh_id')->nullable()->unique();
            $t->unsignedBigInteger('nguoi_xac_minh_id')->nullable(); $t->dateTime('xac_minh_luc')->nullable();
            $t->text('bang_chung_mb')->nullable();
        });
    }
    public function down(): void {
        if(DB::table('sepay_nghiem_thu')->exists()) throw new RuntimeException('Preserve acceptance evidence; no rollback of nonempty table.');
        Schema::dropIfExists('sepay_nghiem_thu');
    }
};
