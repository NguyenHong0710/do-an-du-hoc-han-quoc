<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('yeu_cau_giay_to_truong', function (Blueprint $table) {
            // NULL identifies historical checklists; never infer a supplementary request.
            $table->dateTime('ngay_yeu_cau_bo_sung')->nullable();
            $table->dateTime('han_bo_sung')->nullable();
            $table->dateTime('gui_bo_sung_luc')->nullable();
        });
    }

    public function down(): void
    {
        throw new RuntimeException('Không tự rollback bằng chứng yêu cầu/gửi bổ sung. Cần phương án bảo toàn dữ liệu được duyệt.');
    }
};
