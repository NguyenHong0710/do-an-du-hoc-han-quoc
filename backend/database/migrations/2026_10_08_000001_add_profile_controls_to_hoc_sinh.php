<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hoc_sinh', function (Blueprint $table) {
            $table->boolean('cho_phep_chinh_sua')->default(false);
            $table->dateTime('hoan_tat_luc')->nullable();
            $table->unsignedBigInteger('phien_ban_ho_so')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('hoc_sinh', function (Blueprint $table) {
            $table->dropColumn(['cho_phep_chinh_sua', 'hoan_tat_luc', 'phien_ban_ho_so']);
        });
    }
};
