<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('truong', function (Blueprint $table): void {
            $table->string('ten_tieng_anh', 255)
                ->nullable()
                ->after('ten_tieng_han');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('truong', 'ten_tieng_anh')
            && DB::table('truong')->whereNotNull('ten_tieng_anh')->exists()) {
            throw new RuntimeException('Không thể rollback ten_tieng_anh khi đã có dữ liệu.');
        }

        Schema::table('truong', function (Blueprint $table): void {
            $table->dropColumn('ten_tieng_anh');
        });
    }
};
