<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('truong', function (Blueprint $table) {
            $table->text('dia_chi')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Stop school writes before rollback; never truncate existing addresses.
        foreach (DB::table('truong')->select('dia_chi')->whereNotNull('dia_chi')->cursor() as $school) {
            if (mb_strlen($school->dia_chi, 'UTF-8') > 255) {
                throw new RuntimeException('Không thể rollback: truong.dia_chi còn địa chỉ dài hơn 255 ký tự. Hãy xử lý các địa chỉ này trước khi thử lại.');
            }
        }

        Schema::table('truong', function (Blueprint $table) {
            $table->string('dia_chi', 255)->nullable()->change();
        });
    }
};
