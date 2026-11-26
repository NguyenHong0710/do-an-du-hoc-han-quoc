<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
    public function up(): void
    {
        // Requests are shared by all active Admin/Staff, without mandatory assignment.
        // Keep foreign keys, three status values and completion checks unchanged.
        DB::statement('ALTER TABLE yeu_cau_tu_van DROP CONSTRAINT chk_yeu_cau_tu_van_nhan_vien');
    }
    public function down(): void
    {
        if (DB::table('yeu_cau_tu_van')->where('trang_thai','<>','PENDING')->whereNull('nhan_vien_id')->exists()) {
            throw new RuntimeException('Cannot restore assignment constraint while unassigned processed requests exist.');
        }
        DB::statement("ALTER TABLE yeu_cau_tu_van ADD CONSTRAINT chk_yeu_cau_tu_van_nhan_vien CHECK (trang_thai = 'PENDING' OR nhan_vien_id IS NOT NULL)");
    }
};
