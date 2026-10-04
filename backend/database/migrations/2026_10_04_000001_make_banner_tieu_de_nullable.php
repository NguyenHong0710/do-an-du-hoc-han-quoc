<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('banner', function (Blueprint $table) {
            $table->string('tieu_de', 255)->nullable()->change();
        });
    }

    public function down(): void
    {
        // Stop banner writes before rollback; never invent titles or discard rows.
        if (DB::table('banner')->whereNull('tieu_de')->exists()) {
            throw new RuntimeException('Không thể rollback: banner.tieu_de còn giá trị NULL. Hãy bổ sung tiêu đề thực cho các Banner này trước khi thử lại.');
        }

        Schema::table('banner', function (Blueprint $table) {
            $table->string('tieu_de', 255)->nullable(false)->change();
        });
    }
};
